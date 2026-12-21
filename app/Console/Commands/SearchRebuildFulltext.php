<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * يحذف فهرس FULLTEXT في search_chunks ويبنيه من جديد ليستعيد القرص مساحته: كلمات الصفوف المحذوفة
 * تبقى في ملفاته (fts_*.ibd) ولا تزول إلا بإعادة البناء. لا يمس أي صف في الجدول.
 * أثناء البناء يعتذر البحث للزائر، وتنتظر إعادة فهرسة الكتب: شغّله والمعالجة متوقفة.
 */
class SearchRebuildFulltext extends Command
{
    protected $signature = 'search:rebuild-fulltext {--force : بلا سؤال تأكيد}';

    protected $description = 'Drop and rebuild the search FULLTEXT index to reclaim disk space (search is unavailable meanwhile)';

    private const INDEX = 'search_chunks_norm_ft';

    public function handle(): int
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->error('MySQL only.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('Search will be unavailable while the index is rebuilt. Continue?')) {
            return self::FAILURE;
        }

        $rows = DB::table('search_chunks')->count();

        // الفهرس قد يكون محذوفًا إن انقطع تشغيل سابق بعد الحذف: نكمل بالبناء
        if (DB::select('SHOW INDEX FROM search_chunks WHERE Key_name = ?', [self::INDEX])) {
            $start = microtime(true);
            DB::statement('ALTER TABLE search_chunks DROP INDEX ' . self::INDEX);
            $this->info(sprintf('Dropped in %.1fs.', microtime(true) - $start));
        }

        // كما في الهجرة: كلمات التوقف مع ngram تعطّل البحث بالإنجليزية
        $start = microtime(true);
        DB::statement('SET SESSION innodb_ft_enable_stopword = 0');
        try {
            DB::statement('ALTER TABLE search_chunks ADD FULLTEXT ' . self::INDEX . ' (norm) WITH PARSER ngram');
        } finally {
            DB::statement('SET SESSION innodb_ft_enable_stopword = 1');
        }
        $this->info(sprintf('Built for %d rows in %.1fs.', $rows, microtime(true) - $start));

        return self::SUCCESS;
    }
}
