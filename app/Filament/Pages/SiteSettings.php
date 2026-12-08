<?php

namespace App\Filament\Pages;

use App\Models\SiteSetting;
use App\Support\Site;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * إعدادات الموقع: الاسم والشعار النصي والوصف لكل لغة واجهة.
 * الحقل الفارغ يعني القيمة الافتراضية (config/site.php)، وتظهر في الحقل نصًّا باهتًا.
 */
class SiteSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.site-settings';

    /** @var array<string, ?string> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole(['super_admin', 'admin']);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('System Management');
    }

    public static function getNavigationLabel(): string
    {
        return __('Site settings');
    }

    public function getTitle(): string
    {
        return __('Site settings');
    }

    public function mount(): void
    {
        $chat = \App\Services\BookChatService::access();
        $this->form->fill(collect(self::keys())->mapWithKeys(fn ($k) => [$k => SiteSetting::value($k)])->all()
            + ['comments_require_approval' => \App\Models\Comment::requiresApproval()]
            + ['book_chat_enabled' => $chat['enabled'], 'book_chat_audience' => $chat['audience'],
                'book_chat_roles' => $chat['roles'], 'book_chat_users' => $chat['users']]);
    }

    /** name_ar, name_en, tagline_ar, ... ثم الإعدادات العامة (غير المرتبطة بلغة) */
    public static function keys(): array
    {
        $keys = ['ga_measurement_id'];
        foreach (array_keys(Site::SOCIAL) as $network) {
            $keys[] = "social_{$network}";
        }
        foreach (Site::FIELDS as $field) {
            foreach (array_keys(Site::LOCALES) as $locale) {
                $keys[] = "{$field}_{$locale}";
            }
        }

        return $keys;
    }

    public function form(Form $form): Form
    {
        $tabs = [];
        foreach (Site::LOCALES as $locale => $label) {
            $dir = $locale === 'ar' ? 'rtl' : 'ltr';
            $default = fn (string $field) => config("site.{$field}.{$locale}");

            $tabs[] = Forms\Components\Tabs\Tab::make($label)->schema([
                Forms\Components\TextInput::make("name_{$locale}")
                    ->label(__('Site name'))
                    ->placeholder($default('name'))
                    ->extraInputAttributes(['dir' => $dir])
                    ->maxLength(60),
                Forms\Components\TextInput::make("tagline_{$locale}")
                    ->label(__('Tagline'))
                    ->helperText(__('A short phrase shown under the name in the site header.'))
                    ->placeholder($default('tagline'))
                    ->extraInputAttributes(['dir' => $dir])
                    ->maxLength(80),
                Forms\Components\Textarea::make("description_{$locale}")
                    ->label(__('Site description'))
                    ->helperText(__('Shown on the home page and used by search engines and link previews. About 150 characters.'))
                    ->placeholder($default('description'))
                    ->extraInputAttributes(['dir' => $dir])
                    ->rows(3)
                    ->maxLength(300),
            ]);
        }

        return $form
            ->schema([
                Forms\Components\Placeholder::make('hint')
                    ->hiddenLabel()
                    ->content(__('Leave a field empty to use the default shown in it. A language without a value uses English.')),
                Forms\Components\Tabs::make('languages')->tabs($tabs),
                Forms\Components\Section::make(__('Social accounts'))
                    ->description(__('Full links. Accounts left empty do not appear in the site footer. The X account is also used in shares ("via") and in X threads.'))
                    ->columns(2)
                    ->schema(collect(Site::SOCIAL)->map(fn ($meta, $network) => Forms\Components\TextInput::make("social_{$network}")
                        ->label($meta[0])
                        ->url()
                        ->placeholder(config("site.social.{$network}") ?: 'https://')
                        ->extraInputAttributes(['dir' => 'ltr'])
                        ->maxLength(255))->values()->all()),
                Forms\Components\Section::make(__('Readers\' comments'))
                    ->schema([
                        Forms\Components\Toggle::make('comments_require_approval')
                            ->label(__('Review comments before publishing'))
                            ->helperText(__('On: new comments wait in Dashboard → Comments until you approve them. Off: they appear immediately, and you can still hide or delete them.')),
                    ]),
                Forms\Components\Section::make(__('Ask the book'))
                    ->description(__('The chat window on book pages. Answers cost money (see Book chats for the cost of each conversation); the daily budget stops it for everyone when reached.'))
                    ->schema([
                        Forms\Components\Toggle::make('book_chat_enabled')
                            ->label(__('Open the chat with the book'))
                            ->live()
                            ->helperText(__('Off: the window disappears for everyone, the super admin included.')),
                        Forms\Components\Radio::make('book_chat_audience')
                            ->label(__('Who can use it'))
                            ->options([
                                'super_admin' => __('The super admin only (trial)'),
                                'selected' => __('Chosen roles and members'),
                                'users' => __('All signed-in members'),
                                'everyone' => __('Everyone, including visitors who are not signed in'),
                            ])
                            ->descriptions([
                                'everyone' => __('Visitors get a smaller limit per device (3 questions a minute, 15 a day).'),
                            ])
                            ->default('super_admin')
                            ->live()
                            ->visible(fn (Forms\Get $get) => (bool) $get('book_chat_enabled')),
                        Forms\Components\Select::make('book_chat_roles')
                            ->label(__('Roles'))
                            ->multiple()
                            ->options(fn () => \Spatie\Permission\Models\Role::orderBy('name')->pluck('name', 'name')->all())
                            ->visible(fn (Forms\Get $get) => $get('book_chat_enabled') && $get('book_chat_audience') === 'selected'),
                        Forms\Components\Select::make('book_chat_users')
                            ->label(__('Members'))
                            ->multiple()
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search) => \App\Models\User::where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")->limit(20)->pluck('name', 'id')->all())
                            ->getOptionLabelsUsing(fn (array $values) => \App\Models\User::whereIn('id', $values)->pluck('name', 'id')->all())
                            ->helperText(__('In addition to the chosen roles.'))
                            ->visible(fn (Forms\Get $get) => $get('book_chat_enabled') && $get('book_chat_audience') === 'selected'),
                    ]),
                Forms\Components\Section::make(__('Statistics'))
                    ->schema([
                        Forms\Components\TextInput::make('ga_measurement_id')
                            ->label(__('Google Analytics measurement ID'))
                            ->helperText(__('Starts with G-. Works on the live site only, and visits by book managers are not counted. Leave empty to stop Analytics.'))
                            ->placeholder(config('site.ga_measurement_id') ?: 'G-XXXXXXXXXX')
                            ->extraInputAttributes(['dir' => 'ltr'])
                            ->regex('/^\s*G-[A-Z0-9]{4,20}\s*$/i')
                            ->dehydrateStateUsing(fn ($state) => $state ? strtoupper(trim($state)) : null)
                            ->maxLength(30),
                    ]),
            ])
            ->statePath('data');
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('save')->label(__('Save'))->submit('save'),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();
        SiteSetting::saveMany(collect(self::keys())->mapWithKeys(fn ($k) => [$k => $data[$k] ?? null])->all()
            + ['comments_require_approval' => ! empty($data['comments_require_approval']) ? '1' : '0']
            + [
                'book_chat_enabled' => ! empty($data['book_chat_enabled']) ? '1' : '0',
                // الحقول المخفية (المحادثة مغلقة) تحفظ قيمها السابقة
                'book_chat_audience' => $data['book_chat_audience'] ?? \App\Services\BookChatService::access()['audience'],
                'book_chat_roles' => implode(',', (array) ($data['book_chat_roles'] ?? \App\Services\BookChatService::access()['roles'])),
                'book_chat_users' => implode(',', array_map('intval', (array) ($data['book_chat_users'] ?? \App\Services\BookChatService::access()['users']))),
            ]);

        Notification::make()->title(__('Site settings saved.'))->success()->send();
    }
}
