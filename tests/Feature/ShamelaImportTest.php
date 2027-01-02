<?php

namespace Tests\Feature;

use App\Filament\Pages\ShamelaImport;
use App\Http\Middleware\ShortenUploadNames;
use App\Models\Book;
use App\Models\BookSeries;
use App\Models\User;
use App\Services\ChapterFilesService;
use App\Services\ShamelaImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\GenerateSignedUploadUrl;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

/**
 * استيراد كتاب HTML من الشاملة: التحويل، وبيانات الغلاف، والأجزاء، وحفظ الكتاب مقسمًا.
 */
class ShamelaImportTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('books');
        $this->dir = sys_get_temp_dir() . '/shamela_test_' . uniqid();
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_converts_pages_and_reads_the_cover(): void
    {
        $service = app(ShamelaImportService::class);
        $token = $service->convert([$this->file('book.htm', $this->html('آداب الأكل', [
            $this->title('المقدمة') . 'الحمد لله الذي',
            'أطعمنا وسقانا.</p>' . $this->title('كتاب الطعام') . $this->title('باب التسمية') . 'يسمي الله.',
        ]))]);

        $result = $service->result($token);
        $this->assertSame([
            'title' => 'آداب الأكل', 'author' => 'شهاب الدين الأقفهسي', 'author_death_year' => 1405,
            'editor' => 'عبد الغفار البنداري', 'publisher' => 'دار الكتب العلمية، بيروت', 'publication_year' => 1987,
            'category' => 'الرقائق',
        ], $result['meta']);

        $text = File::get(storage_path("app/private/shamela/{$token}/part_001.txt"));
        // الجملة المقطوعة بين صفحتين موصولة، ورأس الصفحة محذوف، والعنوان الفارغ مضموم إلى ما بعده
        $this->assertStringContainsString("#####\nالمقدمة\n\nالحمد لله الذي أطعمنا وسقانا.\n\n", $text);
        $this->assertStringContainsString("#####\nكتاب الطعام — باب التسمية\n\nيسمي الله.", $text);
        $this->assertStringNotContainsString('(ص:', $text);
        $this->assertSame(3, $result['outputs'][0]['sections']);

        $service->discard($token);
        $this->assertNull($service->result($token));
    }

    public function test_merges_volumes_in_natural_order_from_a_zip(): void
    {
        $zip = new ZipArchive();
        $zip->open("{$this->dir}/b.zip", ZipArchive::CREATE);
        foreach ([10, 2, 1] as $n) {
            $zip->addFromString("كتاب/{$n}.htm", $this->html('كتاب', [$this->title("فصل {$n}") . "نص {$n}."]));
        }
        $zip->addFromString('كتاب/المقدمة.htm', $this->html('كتاب', [$this->title('تمهيد') . 'نص.']));
        $zip->close();

        $service = app(ShamelaImportService::class);
        $token = $service->convert([['path' => "{$this->dir}/b.zip", 'name' => 'b.zip']]);
        $result = $service->result($token);
        $service->discard($token);

        $this->assertSame(['المقدمة.htm', '1.htm', '2.htm', '10.htm'], $result['files']);
        // غلاف واحد لا أربعة
        $this->assertSame(['تمهيد', 'فصل 1', 'فصل 2', 'فصل 10'], array_slice($result['outputs'][0]['titles'], 1));
    }

    public function test_rejects_files_that_are_not_shamela_exports(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('page.html');
        app(ShamelaImportService::class)->convert([$this->file('page.html', '<html><body><p>نص</p></body></html>')]);
    }

    public function test_manager_uploads_reviews_and_saves_a_book(): void
    {
        $page = Livewire::actingAs($this->admin())->test(ShamelaImport::class)
            ->fillForm(['files' => [$this->upload('book.htm', $this->html('آداب الأكل', [$this->title('المقدمة') . 'الحمد لله.', $this->title('باب') . 'نص الباب.']))]])
            ->goToNextWizardStep()
            ->assertHasNoFormErrors()
            ->assertFormSet(['title' => 'آداب الأكل', 'publisher' => 'دار الكتب العلمية، بيروت', 'rights_status' => 'protected', 'rights_death_year' => null])
            ->assertSee('باب');

        // الإقرار بالحقوق شرط للحفظ
        $page->call('save')->assertHasFormErrors(['rights_declaration']);
        $this->assertSame(0, Book::count());

        $page->fillForm(['rights_declaration' => true])->call('save')->assertHasNoFormErrors();
        $book = Book::sole();
        $page->assertRedirect(route('book-import.show', $book->book_identify));

        $this->assertSame('ar', $book->book_language);
        $this->assertSame('protected', $book->rights_status);
        $this->assertStringContainsString('عبد الغفار البنداري', $book->rights_note);
        $this->assertSame(['آداب الأكل', 'شهاب الدين الأقفهسي', 'Arabic'], array_values($book->bookInfos->first()->only('title', 'author', 'language')));
        $this->assertNotNull(Book::sourceTextPath($book->book_identify));
        $this->assertCount(3, app(ChapterFilesService::class)->files($book->book_identify));

        $this->actingAs($this->admin())->get(route('book-import.show', $book->book_identify))->assertOk();
    }

    public function test_saves_each_volume_as_a_book_in_a_series(): void
    {
        Livewire::actingAs($this->admin())->test(ShamelaImport::class)
            ->fillForm(['mode' => 'series', 'files' => [
                $this->upload('002.htm', $this->html('الكتاب الكبير', [$this->title('ثان') . 'نص.'])),
                $this->upload('001.htm', $this->html('الكتاب الكبير', [$this->title('أول') . 'نص.'])),
            ]])
            ->goToNextWizardStep()
            ->fillForm(['rights_declaration' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $books = BookSeries::sole()->books()->with('bookInfos')->get();
        $this->assertSame(['الكتاب الكبير (الجزء 1)', 'الكتاب الكبير (الجزء 2)'], $books->map(fn ($b) => $b->bookInfos->first()->title)->all());
        $this->assertSame([1, 2], $books->pluck('volume_number')->map(fn ($n) => (int) $n)->all());
        $this->assertStringContainsString('أول', Storage::disk('books')->get(Book::sourceTextPath($books[0]->book_identify)));
    }

    public function test_bad_file_keeps_the_manager_on_the_upload_step(): void
    {
        Livewire::actingAs($this->admin())->test(ShamelaImport::class)
            ->fillForm(['files' => [$this->upload('page.html', '<!DOCTYPE html><html><body><p>نص</p></body></html>')]])
            ->goToNextWizardStep()
            ->assertNotified()
            ->assertWizardCurrentStep(1)
            ->assertSet('token', null);
    }

    public function test_failed_save_leaves_no_book_or_files(): void
    {
        $service = app(ShamelaImportService::class);
        $token = $service->convert([$this->file('001.htm', $this->html('كتاب', [$this->title('أ') . 'نص.'])), $this->file('002.htm', $this->html('كتاب', [$this->title('ب') . 'نص.']))], ['split_parts' => true]);
        File::delete(storage_path("app/private/shamela/{$token}/part_002.txt"));

        try {
            $service->import($token, ['title' => 'كتاب', 'language' => 'ar'], null);
            $this->fail('import should have failed');
        } catch (\Throwable $e) {
            $this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
        } finally {
            $service->discard($token);
        }

        $this->assertSame(0, Book::count());
        $this->assertSame(0, BookSeries::count());
        $this->assertSame([], Storage::disk('books')->allFiles());
    }

    public function test_page_is_for_book_managers_only(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/shamela-import')->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/shamela-import')->assertOk();
    }

    public function test_long_arabic_file_names_can_be_uploaded(): void
    {
        $name = str_repeat('كتاب طويل الاسم ', 12) . 'الجزء 2.htm';
        Storage::fake('tmp-for-tests'); // قرص الرفع المؤقت في Livewire أثناء الاختبار
        $url = (new GenerateSignedUploadUrl())->forLocal();

        $paths = $this->actingAs($this->admin())
            ->post($url, ['files' => [UploadedFile::fake()->createWithContent($name, $this->html('كتاب', ['نص.']))]])
            ->assertOk()->json('paths');

        $this->assertLessThan(255, strlen($paths[0]));
        $stored = TemporaryUploadedFile::createFromLivewire($paths[0])->getClientOriginalName();
        $this->assertStringEndsWith('الجزء 2.htm', $stored);
        $this->assertTrue(mb_check_encoding($stored, 'UTF-8'));
        $this->assertSame('001.htm', ShortenUploadNames::shortName('001.htm'));
    }

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');

        return tap(User::factory()->create())->assignRole('super_admin');
    }

    private function title(string $text): string
    {
        return "&#8204;<span class=\"title\">&#8204;{$text}</span></p>";
    }

    private function html(string $title, array $pages): string
    {
        $c = '<font color=#be0000>:</font>';
        $html = "\n<!DOCTYPE html><html lang='ar' dir='rtl'><head><title>{$title}</title></head><body><div class='Main'>\n"
            . "<div class='PageText'><span class='title'>{$title}&nbsp;&nbsp;</span><span class='footnote'>(الأقفهسي)</span>"
            . "<p><span class='title'>القسم:</span> الرقائق<hr><p><span class='title'>الكتاب{$c}</span> {$title}"
            . "<p><span class='title'>المؤلف{$c}</span> شهاب الدين الأقفهسي <font color=#be0000>(</font>ت 808هـ<font color=#be0000>)</font>"
            . "<p><span class='title'>تحقيق{$c}</span> عبد الغفار البنداري<p><span class='title'>الناشر{$c}</span> دار الكتب العلمية، بيروت"
            . "<p><span class='title'>الطبعة{$c}</span> الثانية، 1407 هـ - 1987 م</div>\n";
        foreach ($pages as $i => $page) {
            $html .= "<div class='PageText'><div class='PageHead'><span class='PartName'>{$title}</span><span class='PageNumber'>(ص: " . ($i + 1) . ")</span><hr/></div>{$page}</div>\n";
        }

        return $html . '</div></body></html>';
    }

    /** @return array{path: string, name: string} */
    private function file(string $name, string $content): array
    {
        File::put("{$this->dir}/{$name}", $content);

        return ['path' => "{$this->dir}/{$name}", 'name' => $name];
    }

    private function upload(string $name, string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }
}
