<?php

namespace App\Services;

use Anthropic\Client as AnthropicClient;
use Anthropic\ContractSpendLimitReachedException;
use Anthropic\EnforcedSpendLimitReachedException;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\RateLimitException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\AiPrompt;
use App\Models\ProcessingHistory;
use App\Models\EnhancedText;
use App\Models\TranslatedText;
use App\Models\SummarizedText;
use App\Models\FormattingImprovedText;
use App\Models\BookInfo;
use App\Models\Book;
use App\Helpers\LanguageHelper;

class AiProcessorService
{
    private $apiKey;

    /** المزوّد المختار لهذا الطلب (claude | gemini | local)؛ null = الإعداد العام AI_PROVIDER */
    private ?string $provider = null;

    /** وضع الطابور: لا فحص تكرار بالجلسة (لا جلسة في العامل، والتكرار تمنعه المهام نفسها) */
    private bool $batchMode = false;

    /** توكنات الطلبات منذ آخر تصفير (للتكلفة الفعلية في المعالجة الدفعية) */
    private array $usage = ['input' => 0, 'output' => 0];

    /** هل كان آخر فشل مؤقتًا (حد الطلبات، خطأ خادم، انقطاع) فتصح إعادة المحاولة؟ */
    private bool $lastRetryable = false;

    /** معلومات كتاب جاهزة (عنوان، مؤلف، ملخص) من ترجمة: تُحفظ دون طلب استخراج ثانٍ */
    private bool $preformattedInfo = false;

    /** طلب لا يحتاج تفكيرًا طويلًا (ترجمة المخرجات): تفكير/جهد منخفض لتقليل التكلفة */
    private bool $lowThinking = false;

    /**
     * وضع الالتقاط (للمقارنة): المخرجات تُجمع هنا بدل الحفظ، ولا يُكتب سجل معالجة.
     * null = الحفظ المعتاد.
     *
     * @var array<int, array{type: string, language: string, text: string}>|null
     */
    private ?array $captured = null;

    /** معاملات تُضاف إلى طلب النموذج المحلي (حد المخرج لكل جزء، عقوبة التكرار عند الإعادة) */
    private array $localOverrides = [];

    /** أقصى انتظار لجواب المرحّل بالثواني لطلب تفاعلي ينتظره المتصفح (null: إعداد LOCAL_AI_RELAY_WAIT) */
    private ?int $relayWait = null;

    /**
     * النموذج المحلي والأنواع التي تعيد النص كاملًا (التحسين والترجمة الكاملة وترجماتهما):
     * الناتج الطويل دفعة واحدة يدخل النموذج الصغير في حلقة تكرار، فيُقسّم الفصل إلى أجزاء
     * تُعالج واحدًا واحدًا ثم تُجمع.
     */
    public const LOCAL_SPLIT_TYPES = ['enhance', 'translate'];

    /** طول الجزء التقريبي بالحروف */
    public const LOCAL_PART_CHARS = 9000;

    /** أقصى عدد للأجزاء: المهمة كلها يجب أن تنتهي في مهلة العامل */
    public const LOCAL_MAX_PARTS = 8;

    /** تكثيف النص الأطول من سياق النموذج المحلي (للملخص وأمثاله): طول الجزء، وأقصى عدد للأجزاء في الجولة */
    public const LOCAL_CONDENSE_CHARS = 20000;

    public const LOCAL_CONDENSE_MAX_PARTS = 12;

    public function __construct()
    {
        $this->apiKey = config('services.gemini.api_key');
    }

    /** نمط سلسلة X وعدد تغريداتها (XThreadRules)؛ null = الافتراضي: سلسلة عن الفصل */
    private ?array $threadOptions = null;

    public function threadOptions(?array $options): static
    {
        $this->threadOptions = $options;

        return $this;
    }

    /** يختار المزوّد لهذا الطلب (يختاره المستخدم من صفحة المعالجة) */
    public function useProvider(?string $provider): static
    {
        $this->provider = $provider;

        return $this;
    }

    /** المزوّد الافتراضي: الإعداد العام إن كان متاحًا، وإلا أول مزوّد متاح */
    public function defaultProvider(): ?string
    {
        // للاستعمالات الفورية (اقتراح العناوين، الاستيراد): لا مرحّل ينتظر دقائق
        $available = array_keys(array_filter($this->providers(interactive: true), fn ($p) => $p['available']));
        $configured = config('services.ai.provider');

        return in_array($configured, $available, true) ? $configured : ($available[0] ?? null);
    }

    /**
     * يلتقط المخرجات بدل حفظها (لا كتابة في قاعدة البيانات ولا ملفات)، لمقارنة النماذج.
     * التوجيهات هي نفسها التي تستعملها المعالجة الدفعية.
     */
    public function captureOnly(): static
    {
        $this->captured = [];

        return $this;
    }

    /** المخرجات الملتقطة منذ آخر استدعاء، ثم تُفرغ */
    public function takeCaptured(): array
    {
        $out = $this->captured ?? [];
        if ($this->captured !== null) {
            $this->captured = [];
        }

        return $out;
    }

    /**
     * المخرج الملتقط كما كان سيُحفظ ثم يُرسل للترجمة في المعالجة الدفعية:
     * العنوان بعلامة "Title:" ثم النص منظفًا من تسميات "العنوان:" و"الملخص:".
     */
    public function asTranslationSource(string $processedText): string
    {
        $title = trim($this->extractTitleFromProcessedText($processedText));
        $text = $this->cleanProcessedText($processedText);

        return \App\Services\Batch\InputBuilder::hasRealTitle($title)
            ? \App\Services\Batch\InputBuilder::TITLE_MARKER . ' ' . $title . "\n\n" . $text
            : $text;
    }

    /**
     * المزوّدات المتاحة لمعالجة النصوص مع النموذج وسبب عدم التوفر.
     * $interactive: صفحة المعالج التفاعلي، حيث ينتظر المتصفح الجواب، فلا يُعرض النموذج المحلي عبر المرحّل
     * (قد يتأخر دقائق). المعالجة الدفعية تعرضه دائمًا، والمهام تنتظر الجهاز إن كان مطفأ.
     */
    public function providers(bool $interactive = false): array
    {
        $providers = [
            'claude' => [
                'label' => 'Claude',
                'model' => config('services.anthropic.model'),
                'available' => (bool) config('services.anthropic.api_key'),
            ],
            'gemini' => [
                'label' => 'Gemini',
                'model' => config('services.gemini.model'),
                'available' => (bool) config('services.gemini.api_key'),
            ],
        ];

        // النموذج المحلي يظهر فقط حين يُضبط: عنوانه (اتصال مباشر) أو مفتاح المرحّل (الجهاز يسحب الطلبات)
        $mode = LocalAiRelay::mode();
        if ($mode === 'direct' || ($mode === 'relay' && ! $interactive)) {
            $providers['local'] = [
                'label' => config('services.local_ai.label') ?: 'Local model',
                'model' => config('services.local_ai.model'),
                'available' => true,
                // null = اتصال مباشر (لا حالة)، true/false = هل جهاز المعالجة متصل الآن
                'online' => $mode === 'relay' ? app(LocalAiRelay::class)->isOnline() : null,
            ];
        }

        return $providers;
    }
    
    /**
     * Get book ID from book_identify
     */
    private function getBookId($bookIdentify)
    {
        $book = Book::where('book_identify', $bookIdentify)->first();
        if (!$book) {
            // Create new book record if not exists
            // مجلد قديم بلا سجل كتاب: اللغة تُكشف من نص الفصول (كانت "arabic" دائمًا)
            $detected = app(\App\Services\LanguageDetector::class)->detectBook($bookIdentify);
            $book = Book::create([
                'book_identify' => $bookIdentify,
                'book_language' => $detected ? app(\App\Services\BookSiteService::class)->code($detected) : 'ar',
                'user_id' => auth()->id() ?? 1, // default user
            ]);
        }
        return $book->id;
    }
    
    /**
     * Process text for AI trial (without saving to database)
     */
    public function processTextForTrial($originalText, $processingType, $targetLanguage)
    {
        try {
            // Convert single processing type to array for buildPrompt
            $processingOptions = [$processingType];
            
            // Build prompt
            $prompt = $this->buildPrompt($processingOptions, $targetLanguage);
            
            // Add the original text to the prompt
            $finalPrompt = $prompt . "\n\nالنص الأصلي:\n" . $originalText;
            
            // Call the configured AI provider (AI_PROVIDER)
            $response = $this->callAiModel($finalPrompt);
            
            if ($response['success']) {
                return $response['text'];
            } else {
                throw new \Exception('فشل في معالجة النص: ' . ($response['error'] ?? 'خطأ غير معروف'));
            }
            
        } catch (\Exception $e) {
            Log::error('AI Trial Processing Error', [
                'error' => $e->getMessage(),
                'processing_type' => $processingType,
                'target_language' => $targetLanguage,
                'text_length' => strlen($originalText)
            ]);
            
            throw $e;
        }
    }

    /**
     * Process text with AI based on the specified options
     */
        public function processText($originalText, $processingOptions, $targetLanguage, $bookIdentify, $originalFile)
    {
        // كل نوع بطلب ورد مستقلين. كانت الأنواع تُدمج في توجيه واحد ورد واحد يُحفظ كاملًا تحت
        // كل نوع، فيحوي "دليل القراءة" معلومات الكتاب، و"الملخص" الترجمةَ أيضًا.
        $processingOptions = array_values(array_unique((array) $processingOptions));
        if (count($processingOptions) > 1) {
            return $this->processEachType($originalText, $processingOptions, $targetLanguage, $bookIdentify, $originalFile);
        }

        $startTime = microtime(true);
        
        Log::info('=== AI PROCESSING START ===', [
            'book_identify' => $bookIdentify,
            'original_file' => $originalFile,
            'processing_options' => $processingOptions,
            'target_language' => $targetLanguage,
            'text_length' => strlen($originalText)
        ]);
        
        try {
            // Get actual book ID from book_identify
            $bookId = $this->getBookId($bookIdentify);
            
            Log::info('Book ID retrieved', [
                'book_identify' => $bookIdentify,
                'book_id' => $bookId
            ]);
            
            // فحص لتجنب معالجة متكررة لنفس النص
            $textHash = md5($originalText . serialize($processingOptions) . $targetLanguage);
            $sessionKey = 'processed_texts_' . $bookId;
            $processedTexts = $this->batchMode ? [] : session($sessionKey, []);

            if (in_array($textHash, $processedTexts)) {
                Log::info('Text already processed, skipping', [
                    'book_id' => $bookId,
                    'text_hash' => $textHash,
                    'processing_options' => $processingOptions
                ]);
                
                return [
                    'success' => true,
                    'text' => 'النص تمت معالجته مسبقاً',
                    'processing_time' => 0,
                    'skipped' => true
                ];
            }
            
            // Log processing start (minimal logging)
            $this->logProcessingHistory($bookId, $originalFile, $processingOptions, $targetLanguage, 'in_progress');
            
            // Build prompt (مع قواعد الحقوق حسب حالة الكتاب)
            $prompt = $this->buildPrompt($processingOptions, $targetLanguage, Book::find($bookId));

            Log::info('Prompt built successfully', [
                'prompt_length' => strlen($prompt),
                'processing_options' => $processingOptions
            ]);
            
            // النص الأصلي بعد التوجيه (أو جزء منه، للنموذج المحلي والنص الطويل)
            $response = $this->checkLocalOutput($this->callOnText($originalText, $processingOptions,
                fn (string $part, int $i, int $n) => $prompt . self::partNote($i, $n) . "\n\nالنص الأصلي:\n" . $part, condense: true), $processingOptions);
            
            if ($response['success']) {
                Log::info('AI API call successful', [
                    'response_length' => strlen($response['text']),
                    'processing_options' => $processingOptions
                ]);
                
                // Save results
                $this->saveResults($response['text'], $processingOptions, $targetLanguage, $bookId, $originalFile);
                
                Log::info('Results saved successfully', [
                    'book_id' => $bookId,
                    'processing_options' => $processingOptions
                ]);
                
                // Log successful processing
                $processingTime = round((microtime(true) - $startTime) * 1000);
                $this->logProcessingHistory($bookId, $originalFile, $processingOptions, $targetLanguage, 'success', null, $processingTime);
                
                // تحديث الجلسة لتتبع النصوص المعالجة
                if (! $this->batchMode) {
                    $processedTexts[] = $textHash;
                    session([$sessionKey => $processedTexts]);
                }
                
                Log::info('=== AI PROCESSING COMPLETED SUCCESSFULLY ===', [
                    'processing_time_ms' => $processingTime,
                    'book_id' => $bookId,
                    'text_hash' => $textHash
                ]);
                
                return [
                    'success' => true,
                    'text' => $response['text'],
                    'processing_time' => $processingTime
                ];
            } else {
                Log::error('AI API call failed', [
                    'error' => $response['error'],
                    'processing_options' => $processingOptions
                ]);
                
                // Log failed processing
                $this->logProcessingHistory($bookId, $originalFile, $processingOptions, $targetLanguage, 'failed', $response['error']);
                
                return $response;
            }
            
        } catch (\Exception $e) {
            Log::error('AI Processing Error: ' . $e->getMessage());
            
            // Get book ID for error logging
            $bookId = $this->getBookId($bookIdentify);
            
            // Log failed processing
            $this->logProcessingHistory($bookId, $originalFile, $processingOptions, $targetLanguage, 'failed', $e->getMessage());
            
            return [
                'success' => false,
                'error' => 'خطأ في معالجة النص: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * يعالج عدة أنواع على النص نفسه: طلب لكل نوع. معلومات الكتاب أولًا، لتستفيد بقية الأنواع
     * من العنوان والمؤلف الصحيحين في {book_title} و{book_author}.
     */
    private function processEachType($originalText, array $types, $targetLanguage, $bookIdentify, $originalFile): array
    {
        usort($types, fn ($a, $b) => ($b === 'extract_info') <=> ($a === 'extract_info'));
        $labels = $this->getAvailableProcessingOptions();

        $texts = [];
        $done = [];
        $errors = [];
        $time = 0;
        foreach ($types as $type) {
            $result = $this->processText($originalText, [$type], $targetLanguage, $bookIdentify, $originalFile);
            $label = $labels[$type] ?? $type;
            $time += (int) ($result['processing_time'] ?? 0);
            if ($result['success']) {
                $done[] = $label;
                $texts[] = "## {$label}\n\n" . ($result['text'] ?? '');
            } else {
                $errors[] = "{$label}: " . ($result['error'] ?? '');
            }
        }

        $text = implode("\n\n---\n\n", $texts);
        if ($errors === []) {
            return ['success' => true, 'text' => $text, 'processing_time' => $time];
        }

        return [
            'success' => false,
            'text' => $text ?: null,
            'error' => implode(' | ', $errors) . ($done ? ' — ' . __('Saved: :types', ['types' => implode('، ', $done)]) : ''),
            'processing_time' => $time,
        ];
    }

    /**
     * Build prompt from database prompts
     */
    private function buildPrompt($processingOptions, $targetLanguage, ?Book $book = null)
    {
        $combinedPrompt = '';
        // عنوان الكتاب ومؤلفه لمتغيرات التوجيه {book_title} و {book_author}: بلغة الطلب إن كانت
        // حقيقية، وإلا بلغة الكتاب الأصلية (لا "غير محدد")
        $known = $book ? $this->knownBookInfo($book->id, $targetLanguage) : null;
        $bookInfo = $known ? (object) [
            'title' => $known['current_title'] ?: $known['title'],
            'author' => $known['current_author'] ?: $known['author'],
        ] : null;
        
        // Get prompts from database with language-specific fallback logic
        foreach ($processingOptions as $option) {
            Log::info('Looking for prompt with type: ' . $option);
            
            // Handle fallback for old improve_formatting requests
            $searchOption = $option;
            if ($option === 'improve_formatting') {
                $searchOption = 'improve_format';
                Log::info('Using fallback: improve_formatting -> improve_format');
            }
            
            // First, try to find language-specific prompt based on target language
            $prompt = null;
            $targetLanguageLower = strtolower($targetLanguage);
            
            // Map common language names to prompt language codes
            $languageMap = [
                'arabic' => 'arabic',
                'english' => 'english',
                'german' => 'english', // Use English prompt for German processing
                'french' => 'english', // Use English prompt for French processing
                'spanish' => 'english', // Use English prompt for Spanish processing
                'italian' => 'english', // Use English prompt for Italian processing
                'portuguese' => 'english', // Use English prompt for Portuguese processing
                'russian' => 'english', // Use English prompt for Russian processing
                'chinese' => 'english', // Use English prompt for Chinese processing
                'japanese' => 'english', // Use English prompt for Japanese processing
                'korean' => 'english', // Use English prompt for Korean processing
                'turkish' => 'english', // Use English prompt for Turkish processing
                'persian' => 'english', // Use English prompt for Persian processing
                'urdu' => 'english', // Use English prompt for Urdu processing
                'hindi' => 'english', // Use English prompt for Hindi processing
                'bengali' => 'english', // Use English prompt for Bengali processing
                'indonesian' => 'english', // Use English prompt for Indonesian processing
            ];
            
            $promptLanguage = $languageMap[$targetLanguageLower] ?? 'english';
            
            // Try to get language-specific prompt
            $prompt = AiPrompt::active()
                ->byType($searchOption)
                ->byLanguage($promptLanguage)
                ->first();
                
            // If no language-specific prompt found, fallback to any available prompt
            if (!$prompt) {
                Log::info('No language-specific prompt found for ' . $promptLanguage . ', trying fallback');
                $prompt = AiPrompt::active()
                    ->byType($searchOption)
                    ->first();
            }
                
            if ($prompt) {
                Log::info('Found prompt: ' . $prompt->name . ' (ID: ' . $prompt->id . ', Language: ' . $prompt->language . ')');
                // Replace {language} placeholder with the target language
                $promptText = str_replace('{language}', $targetLanguage, $prompt->prompt_text);
                // حساب المكتبة على X: يكتب النموذج الرمز {handle}، ويُستبدل بالحساب الحالي عند العرض
                // (فتغيير X_HANDLE لاحقًا يسري على السلاسل القديمة أيضًا)
                $promptText = str_replace('{x_handle_line}', $prompt->language === 'arabic'
                    ? 'وادعُ لمتابعة حساب المكتبة بكتابة الرمز {handle} كما هو (سيُستبدل باسم الحساب).'
                    : 'Invite readers to follow the library account by writing the token {handle} exactly as written (it will be replaced by the account name).', $promptText);

                // قواعد حقوق المؤلف حسب حالة الكتاب (محمي/ملك عام) لما يُنشر للعامة
                $promptText = \App\Support\CopyrightRules::fill(
                    $promptText, $searchOption, $book, $prompt->language === 'arabic' ? 'arabic' : 'english',
                    $bookInfo?->title, $bookInfo?->author
                );
                // بنية السلسلة: تعريف بالكتاب ورابطه أولًا، ثم بلا تكرار للعنوان والمؤلف، بالنمط والعدد المختارين
                if ($searchOption === 'x_thread') {
                    $promptText = \App\Support\XThreadRules::apply($promptText, $this->threadOptions,
                        $prompt->language === 'arabic' ? 'arabic' : 'english', $bookInfo?->title, $bookInfo?->author);
                }
                $combinedPrompt .= $promptText . "\n\n";
            } else {
                Log::error('No prompt found for type: ' . $searchOption);
            }
        }
        
        // Add additional instructions for multiple processing types based on language
        $additionalInstructions = "\n\n";
        
        // Use language-appropriate additional instructions
        if ($promptLanguage === 'arabic') {
            $additionalInstructions .= "**تعليمات مهمة إضافية:**\n";
            $additionalInstructions .= "- اكتب النص مباشرة باللغة المطلوبة دون مقدمة أو شرح\n";
            $additionalInstructions .= "- لا تضيف عبارات مثل 'Here is the processed text' أو 'This is the translation'\n";
            $additionalInstructions .= "- لا تشرح ما فعلت، فقط اكتب النص المطلوب\n";
            $additionalInstructions .= "- ابدأ النص مباشرة دون أي مقدمة أو عنوان\n";
            
            if (count($processingOptions) > 1) {
                $additionalInstructions .= "- قم بمعالجة جميع الأنواع المطلوبة في نفس النص\n";
                $additionalInstructions .= "- اكتب كل نوع معالجة في قسم منفصل\n";
            }
        } else {
            $additionalInstructions .= "**Important Additional Instructions:**\n";
            $additionalInstructions .= "- Write the text directly in {$targetLanguage} without introduction or explanation\n";
            $additionalInstructions .= "- Do not add phrases like 'Here is the processed text' or 'This is the translation'\n";
            $additionalInstructions .= "- Do not explain what you did, just write the required text\n";
            $additionalInstructions .= "- Start the text directly without any introduction or header\n";
            
            if (count($processingOptions) > 1) {
                $additionalInstructions .= "- Process all required types in the same text\n";
                $additionalInstructions .= "- Write each processing type in a separate section\n";
            }
        }
        
        $combinedPrompt .= $additionalInstructions;
        
        return $combinedPrompt;
    }
    
    // ---------------------------------------------------------------------
    // المعالجة الدفعية (الطابور)
    // ---------------------------------------------------------------------

    /**
     * مهمة واحدة من الطابور: نوع واحد بلغة واحدة على نص (فصل، بداية الكتاب، أو ملخصات الفصول).
     * تمر بالمسار نفسه للصفحة التفاعلية (التوجيهات وقواعد الحقوق والحفظ)، مع التوكنات وقابلية الإعادة.
     *
     * @return array{success: bool, error?: string, input_tokens: int, output_tokens: int, retryable: bool}
     */
    public function runTask(string $text, string $type, string $language, string $bookIdentify, string $originalFile): array
    {
        $this->startTask();
        $result = $this->processText($text, [$type], $language, $bookIdentify, $originalFile);

        return $this->taskResult($result);
    }

    /**
     * ترجمة مُخرج أساسي (ملخص، دليل، تغريدات...) إلى لغة أخرى مع الحفاظ على بنيته،
     * ثم حفظه تحت نوعه الأصلي بتلك اللغة (ملخص إنجليزي في جدول الملخصات، لا الترجمات).
     */
    public function translateTask(string $sourceText, string $type, string $fromLanguage, string $language, string $bookIdentify, string $originalFile): array
    {
        $this->startTask();
        $bookId = $this->getBookId($bookIdentify);

        $format = $type === 'extract_info'
            ? "The text has the book title on the first line, the author on the second line, then a summary. Keep exactly this format. Use the book's well-known published title in {$language} if one exists, and the conventional spelling of the author's name.\n"
            : '';
        $prompt = fn (string $part, int $i, int $n) => <<<PROMPT
        Translate the following text from {$fromLanguage} into {$language}.
        {$format}- Keep exactly the same structure: headings, lists, numbering, paragraphs, line breaks and emphasis.
        - If the first line starts with "Title:", keep the word "Title:" exactly as written (in English) and translate only the title after it.
        - Keep these tokens exactly as written, untranslated: {link}, {book_link}, {link:N} (N is a number) and {handle}.
        - Keep separator lines (such as --- or numbering like 1/ 2/) as they are.
        - If a line starts with a label such as "Keywords:" or "الكلمات المفتاحية:", translate the label and the keywords.
        - Use the conventional spelling of names in {$language}. Translate faithfully; add nothing and leave nothing out.
        - Reply with the translation only, no notes.{$this->partNoteFor($i, $n)}

        TEXT:
        {$part}
        PROMPT;

        $this->lowThinking = true;
        try {
            $response = $this->checkLocalOutput($this->callOnText($sourceText, [$type], $prompt), [$type], $sourceText);
        } finally {
            $this->lowThinking = false;
        }
        if (! $response['success']) {
            $this->logProcessingHistory($bookId, $originalFile, [$type], $language, 'failed', $response['error']);

            return $this->taskResult($response);
        }

        // إن ترجم النموذج كلمة "Title:" نفسها ("Titre :" مثلًا) نعيدها، ليُلتقط العنوان ولا يبقى في النص
        if (str_starts_with(ltrim($sourceText), 'Title:')) {
            $response['text'] = preg_replace('/^\s*[^\n:：]{1,25}[:：]\s*/u', 'Title: ', ltrim($response['text']), 1);
        }

        try {
            $this->preformattedInfo = $type === 'extract_info';
            $this->saveResults($response['text'], [$type], $language, $bookId, $originalFile);
        } finally {
            $this->preformattedInfo = false;
        }
        $this->logProcessingHistory($bookId, $originalFile, [$type], $language, 'success');

        return $this->taskResult(['success' => true]);
    }

    private function startTask(): void
    {
        $this->batchMode = true;
        $this->usage = ['input' => 0, 'output' => 0];
        $this->lastRetryable = false;
    }

    private function taskResult(array $result): array
    {
        return [
            'success' => (bool) ($result['success'] ?? false),
            'error' => $result['error'] ?? null,
            'input_tokens' => $this->usage['input'],
            'output_tokens' => $this->usage['output'],
            'retryable' => ! ($result['success'] ?? false) && $this->lastRetryable,
        ];
    }

    /** طلب مباشر للنموذج بلا حفظ، لمهام مساعدة صغيرة (مثل اقتراح عناوين الفصول) */
    public function complete(string $prompt): array
    {
        return $this->callAiModel($prompt);
    }

    /** طلب مباشر بتفكير منخفض (ترجمة قصيرة)، مع توكناته */
    public function completeLight(string $prompt): array
    {
        $this->usage = ['input' => 0, 'output' => 0];
        $this->lowThinking = true;
        try {
            return $this->callAiModel($prompt) + ['input_tokens' => $this->usage['input'], 'output_tokens' => $this->usage['output']];
        } finally {
            $this->lowThinking = false;
        }
    }

    /** طلب محادثة جارٍ: تعليمات النظام والرسائل وسقف المخرج (null: طلب عادي بنص واحد) */
    private ?array $chat = null;

    /**
     * محادثة متعددة الرسائل (Gemini أو Claude): تعليمات نظام ثابتة (تُخزَّن مؤقتًا لدى المزوّد فتقل
     * تكلفة الأسئلة التالية) ثم الرسائل [['role' => user|assistant, 'content' => ...], ...].
     * الجواب الذي يبلغ السقف يُعاد مقطوعًا (truncated) لا خطأً.
     */
    public function chat(string $system, array $messages, int $maxTokens): array
    {
        $this->usage = ['input' => 0, 'output' => 0];
        $this->chat = ['system' => $system, 'messages' => $messages, 'max' => $maxTokens, 'truncated' => false];
        $this->lowThinking = true;
        try {
            $result = match ($this->provider ?? config('services.ai.provider')) {
                'claude' => $this->callClaudeAPI(''),
                'local' => ['success' => false, 'error' => 'The local model is not available for chat'],
                default => $this->callGeminiAPI(''),
            };

            return $result + ['input_tokens' => $this->usage['input'], 'output_tokens' => $this->usage['output'], 'truncated' => $this->chat['truncated']];
        } finally {
            $this->chat = null;
            $this->lowThinking = false;
        }
    }

    /**
     * يرسل الطلب إلى مزوّد الذكاء الاصطناعي المختار في AI_PROVIDER (claude أو gemini).
     * يعيد دائمًا: ['success' => true, 'text' => ...] أو ['success' => false, 'error' => ...]
     */
    private function callAiModel(string $prompt): array
    {
        return match ($this->provider ?? config('services.ai.provider')) {
            'claude' => $this->callClaudeAPI($prompt),
            'local' => $this->callOpenAiCompatible($prompt),
            default => $this->callGeminiAPI($prompt),
        };
    }

    /** الأنواع التي يطلب توجيهها سطر عنوان (العنوان: أو Title:) */
    private const TITLED_TYPES = ['summarize', 'improve_format'];

    /**
     * فحص صيغة مخرج النموذج المحلي قبل الحفظ: النموذج المحلي قد يعتذر ("زودني بالنص")
     * أو يعيد المدخل كما هو، فيُحفظ ذلك ملخصًا. يُعد فشلًا قابلًا للإعادة (أو للتحويل إلى Gemini).
     * لا يمس Gemini وClaude.
     */
    private function checkLocalOutput(array $response, array $types, ?string $source = null): array
    {
        if (! ($response['success'] ?? false) || ($this->provider ?? config('services.ai.provider')) !== 'local') {
            return $response;
        }
        $text = trim($response['text']);

        if ($source !== null && $text === trim($source)) {
            $error = 'أعاد النموذج المحلي النص دون ترجمة';
        } elseif (array_intersect($types, self::TITLED_TYPES)
            // أول سطر: "العنوان:" أو "Title:" أو تسمية مترجمة قصيرة ("Titre :")، مع # أو ** اختياريًا
            && ! preg_match('/^[#*\s]*[^\n:：]{1,25}[:：]/u', $text)) {
            $error = 'خرج النموذج المحلي عن الصيغة المطلوبة (لا سطر عنوان)، وربما اعتذر عن المهمة';
        } else {
            return $response;
        }

        Log::warning('Local AI output rejected', ['reason' => $error, 'types' => $types, 'start' => mb_substr($text, 0, 200)]);
        $this->lastRetryable = true;

        return ['success' => false, 'error' => $error];
    }

    /**
     * يرسل النص مع توجيهه. للنموذج المحلي وأنواع النص الكامل: النص الطويل يُقسّم على حدود الفقرات،
     * وكل جزء بطلب، ثم تُجمع الأجزاء بالترتيب. وكل ناتج يُفحص من التكرار.
     * $prompt(جزء النص، رقمه، عدد الأجزاء) يبني التوجيه؛ لجزء واحد يطابق التوجيه المعتاد تمامًا.
     */
    private function callOnText(string $text, array $types, \Closure $prompt, bool $condense = false): array
    {
        $local = ($this->provider ?? config('services.ai.provider')) === 'local';
        if (! $local) {
            return $this->callAiModel($prompt($text, 1, 1));
        }
        if (! array_intersect($types, self::LOCAL_SPLIT_TYPES)) {
            // الملخص والمقال ودليل القراءة... يحتاج النص كله في طلب واحد: الأطول من سياق النموذج يُكثَّف أولًا
            // (لا للترجمة: الترجمة المكثفة ليست ترجمة)
            if ($condense && mb_strlen($prompt($text, 1, 1)) > $this->localPromptBudget()) {
                $condensed = $this->condenseForLocal($text, fn (string $t) => mb_strlen($prompt($t, 1, 1)) <= $this->localPromptBudget());
                if (! $condensed['success']) {
                    return $condensed;
                }
                $text = $condensed['text'];
            }

            return $this->callAiModel($prompt($text, 1, 1));
        }

        $parts = self::splitText($text, self::LOCAL_PART_CHARS);
        $n = count($parts);
        if ($n > self::LOCAL_MAX_PARTS) {
            return ['success' => false, 'error' => 'الفصل أطول من أن يعالجه النموذج المحلي (' . number_format(mb_strlen($text))
                . ' حرف، والحد نحو ' . number_format(self::LOCAL_MAX_PARTS * self::LOCAL_PART_CHARS) . '): عالجه بـ Gemini أو قسّمه'];
        }

        $out = [];
        foreach ($parts as $i => $part) {
            $response = $this->callLocalPart($prompt($part, $i + 1, $n), $part);
            if (! $response['success']) {
                return $n === 1 ? $response : ['success' => false, 'error' => 'الجزء ' . ($i + 1) . ' من ' . $n . ': ' . $response['error']];
            }
            // الأجزاء التالية امتداد للفصل: لا سطر عنوان فيها وإن كتبه النموذج
            $out[] = $i === 0 ? $response['text'] : preg_replace('/^\s*[#*]*\s*(Title|العنوان)\s*[:：][^\n]*\n*/iu', '', $response['text'], 1);
        }

        return ['success' => true, 'text' => implode("\n\n", $out)];
    }

    /**
     * أطول توجيه (بالحروف) يتسع له سياق النموذج المحلي مع مخرجه. تقدير متحفظ: نحو 2.5 حرف للتوكن
     * (العربية أكثف من الإنجليزية)، ويُحجز للمخرج 4000 توكن وهامش صغير.
     */
    private function localPromptBudget(): int
    {
        $context = (int) config('services.local_ai.context') ?: 16384;

        return (int) (max(2048, $context - 4000 - 512) * 2.5);
    }

    /**
     * يكثّف نصًا أطول من سياق النموذج المحلي جزءًا جزءًا (كل جزء إلى نحو ربعه، بلغته، بلا عنوان)،
     * ثم تُجمع الأجزاء المكثفة بالترتيب، فتعمل المهمة الأصلية (الملخص مثلًا) على الفصل كله لا على أوله.
     * يكرر الجولة إن بقي النص طويلًا (كتاب كامل مثلًا)، بحد أقصى ثلاث جولات.
     *
     * @param  \Closure(string): bool  $fits
     */
    private function condenseForLocal(string $text, \Closure $fits): array
    {
        for ($round = 1; $round <= 3; $round++) {
            $parts = self::splitText($text, self::LOCAL_CONDENSE_CHARS);
            if (count($parts) > self::LOCAL_CONDENSE_MAX_PARTS) {
                return ['success' => false, 'error' => 'النص أطول من أن يكثّفه النموذج المحلي (' . number_format(mb_strlen($text))
                    . ' حرف، أكبر بكثير من فصل عادي): غالبًا دُمجت فيه عدة فصول، فقسّمه من مدير الملفات، أو عالجه بـ Gemini'];
            }
            Log::info('Local AI condensing long text', ['round' => $round, 'chars' => mb_strlen($text), 'parts' => count($parts)]);

            $out = [];
            $n = count($parts);
            foreach ($parts as $i => $part) {
                $k = $i + 1;
                $response = $this->callLocalPart(<<<PROMPT
                The following is part {$k}/{$n} of a longer text. Condense it to about a quarter of its length.
                - Write in the same language as the text.
                - Keep every main idea, argument, event, example, name, date and number, in the original order.
                - No title, no introduction, no comments about the task: reply with the condensed text only.

                TEXT:
                {$part}
                PROMPT, $part);
                if (! $response['success']) {
                    return ['success' => false, 'error' => 'تكثيف الجزء ' . $k . ' من ' . $n . ': ' . $response['error']];
                }
                $out[] = trim($response['text']);
            }
            $text = implode("\n\n", $out);
            if ($fits($text)) {
                return ['success' => true, 'text' => $text];
            }
        }

        return ['success' => false, 'error' => 'النص أطول من سياق النموذج المحلي حتى بعد تكثيفه: عالجه بـ Gemini'];
    }

    /**
     * جزء واحد بالنموذج المحلي: حد المخرج على قدر الجزء (فالحلقة تتوقف مبكرًا بدل أن تستهلك الحد كله)،
     * وإن كرر النموذج نفسه أو بلغ الحد يُعاد الجزء مرة بعقوبة تكرار.
     */
    private function callLocalPart(string $prompt, string $part): array
    {
        $limit = (int) config('services.local_ai.max_tokens') ?: 8000;
        // نحو 2.65 حرف عربي للتوكن؛ الترجمة قد تطول (الأردية أكثر توكنات)، فالحد ضعف تقدير المدخل تقريبًا
        $cap = min($limit, max(2048, (int) ceil(mb_strlen($part) / 1.4)));

        $response = ['success' => false, 'error' => ''];
        foreach ([[], ['frequency_penalty' => 0.4, 'presence_penalty' => 0.2]] as $attempt => $extra) {
            $this->localOverrides = ['max_tokens' => $cap] + $extra;
            try {
                $response = $this->callAiModel($prompt);
            } finally {
                $this->localOverrides = [];
            }

            if ($response['success'] && ($loop = self::repetition($response['text'], $part))) {
                Log::warning('Local AI repetition', ['reason' => $loop, 'attempt' => $attempt + 1, 'tail' => mb_substr($response['text'], -200)]);
                $response = ['success' => false, 'error' => $loop];
            } elseif ($response['success'] || empty($response['truncated'])) {
                return $response; // نجح، أو خطأ آخر (اتصال، سياق...) لا تفيده الإعادة هنا
            } else {
                $response['error'] = 'دخل النموذج المحلي في حلقة تكرار (بلغ حد المخرج)';
            }
        }

        $this->lastRetryable = true;

        return $response;
    }

    /** تنبيه للنموذج حين يكون النص جزءًا من فصل؛ فارغ لنص كامل (فلا يتغير التوجيه المعتاد) */
    private static function partNote(int $i, int $n): string
    {
        if ($n <= 1) {
            return '';
        }

        return "\n\nملاحظة: هذا هو الجزء {$i} من {$n} من الفصل نفسه. عالج هذا الجزء وحده كاملًا دون اختصار."
            . ($i > 1 ? ' لا تكتب سطر عنوان ولا مقدمة ولا خاتمة؛ ابدأ مباشرة بالنص، فهو تكملة لما قبله.' : '');
    }

    private function partNoteFor(int $i, int $n): string
    {
        if ($n <= 1) {
            return '';
        }

        return "\n- This is part {$i} of {$n} of the same chapter. Translate this part completely."
            . ($i > 1 ? ' It continues the previous part: do not add a title line, introduction or conclusion.' : '');
    }

    /**
     * يقسم النص على حدود الفقرات إلى أجزاء متقاربة لا يتجاوز كل منها $size تقريبًا.
     * الفقرة الأطول من الحد تُقسم على حدود الجمل.
     *
     * @return list<string>
     */
    public static function splitText(string $text, int $size): array
    {
        $text = trim($text);
        $length = mb_strlen($text);
        if ($length <= (int) ($size * 1.2)) {
            return [$text];
        }
        $target = (int) ceil($length / (int) ceil($length / $size)); // أجزاء متساوية تقريبًا

        // قطع بفاصلها قبلها: الفقرات بسطر جديد، وجمل الفقرة الطويلة بمسافة
        $pieces = [];
        foreach (preg_split('/
/u', $text) as $paragraph) {
            if (mb_strlen($paragraph) <= $target) {
                $pieces[] = ["
", $paragraph];
                continue;
            }
            $sep = "
";
            foreach (preg_split('/(?<=[.!?؟۔…])\s+/u', $paragraph) as $sentence) {
                while (mb_strlen($sentence) > $target) { // جملة بلا علامات ترقيم
                    $pieces[] = [$sep, mb_substr($sentence, 0, $target)];
                    $sentence = mb_substr($sentence, $target);
                    $sep = ' ';
                }
                $pieces[] = [$sep, $sentence];
                $sep = ' ';
            }
        }

        $parts = [];
        $current = '';
        foreach ($pieces as [$sep, $piece]) {
            if ($current !== '' && mb_strlen($current) + mb_strlen($piece) + 1 > $target) {
                $parts[] = trim($current);
                $current = $piece;
            } else {
                $current = $current === '' ? $piece : $current . $sep . $piece;
            }
        }
        if (trim($current) !== '') {
            $parts[] = trim($current);
        }

        return $parts;
    }

    /**
     * علامات حلقة التكرار في ناتج النموذج المحلي، أو null إن بدا سليمًا:
     * عبارة تتكرر متتالية، أو جملة طويلة تتكرر مرات، أو ناتج أطول من مدخله بكثير.
     */
    public static function repetition(string $output, string $input): ?string
    {
        $out = mb_strlen($output);
        if ($out > 2000 && $out > 2.5 * max(1, mb_strlen($input))) {
            return 'الناتج أطول من المدخل بكثير: دخل النموذج المحلي في حلقة تكرار على الأرجح';
        }
        if (preg_match('/(.{6,120}?)(?:\s*\1){5,}/su', $output)) {
            return 'كرر النموذج المحلي العبارة نفسها متتالية (حلقة تكرار)';
        }
        // جمل طويلة مكررة: نسبة كبيرة من النص (مقاطع أُعيدت)، أو جملة واحدة مرات كثيرة. تكرار قليل
        // طبيعي في الروايات ("صاحت فلانة." أربع مرات)، ويُقارن بتكرار المدخل نفسه (نص PDF قد يتكرر فيه شيء)
        [$ratio, $most] = self::duplicateSentences($output);
        if ($ratio > self::duplicateSentences($input)[0] + 0.15 || $most >= 8) {
            return 'كرر النموذج المحلي الجمل نفسها مرات (حلقة تكرار)';
        }

        return null;
    }

    /** نسبة الجمل الطويلة المكررة في النص، وأكثر عدد تكررت به جملة واحدة */
    private static function duplicateSentences(string $text): array
    {
        $sentences = array_filter(array_map('trim', preg_split('/(?<=[.!?؟۔])\s+|\n+/u', $text)), fn ($s) => mb_strlen($s) >= 30);
        if (count($sentences) < 8) {
            return [0.0, 0];
        }
        $counts = array_count_values($sentences);

        return [(count($sentences) - count($counts)) / count($sentences), max($counts)];
    }

    /**
     * طلب قصير للنموذج المحلي جوابه JSON مقيّد بمخطط (response_format، يدعمه Ollama وLM Studio)،
     * مباشرة أو عبر المرحّل. لتصميم الغلاف وأمثاله.
     *
     * @return array{success: bool, data?: array, error?: string, input_tokens: int, output_tokens: int}
     */
    public function localJson(string $prompt, array $schema, float $temperature = 0.7, int $maxTokens = 2000, ?int $relayWait = null): array
    {
        $this->usage = ['input' => 0, 'output' => 0];
        $this->relayWait = $relayWait;
        $this->localOverrides = [
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'result', 'strict' => true, 'schema' => $schema]],
        ];
        try {
            $response = $this->callOpenAiCompatible($prompt);
        } finally {
            $this->localOverrides = [];
            $this->relayWait = null;
        }
        $usage = ['input_tokens' => $this->usage['input'], 'output_tokens' => $this->usage['output']];
        if (! $response['success']) {
            return ['success' => false, 'error' => $response['error']] + $usage;
        }

        // بعض النماذج تحيط الـ JSON بسياج ```json رغم المخطط
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim($response['text']));
        $data = json_decode($text, true);

        return is_array($data)
            ? ['success' => true, 'data' => $data] + $usage
            : ['success' => false, 'error' => 'أعاد النموذج المحلي جوابًا ليس JSON صالحًا'] + $usage;
    }

    /**
     * نموذج محلي بواجهة متوافقة مع OpenAI (Ollama أو LM Studio): POST {base_url}/chat/completions
     * مباشرة (التطوير)، أو عبر المرحّل حيث يسحب جهاز المعالجة الطلب (الإنتاج). الجواب يُفسَّر بالطريقة نفسها.
     */
    private function callOpenAiCompatible(string $prompt): array
    {
        $cfg = config('services.local_ai');
        $mode = LocalAiRelay::mode();
        if ($mode === null) {
            return ['success' => false, 'error' => 'النموذج المحلي غير مضبوط (LOCAL_AI_BASE_URL أو LOCAL_AI_RELAY_TOKEN)'];
        }
        $payload = [
            'model' => $cfg['model'],
            'messages' => [['role' => 'user', 'content' => $this->cleanText($prompt)]],
            'temperature' => $cfg['temperature'],
            'max_tokens' => $cfg['max_tokens'],
            // النماذج التي "تفكر" (Qwen وأمثاله): التفكير يبطئ ولا يحسّن التلخيص والترجمة هنا
            'reasoning_effort' => 'none',
            'stream' => false,
        ];
        $payload = array_merge($payload, $this->localOverrides);

        if ($mode === 'relay') {
            $reply = app(LocalAiRelay::class)->send($payload, $this->relayWait ?? ($cfg['relay_wait'] ?: 780));
            if ($reply['error'] !== null) {
                Log::error('Local AI relay error: ' . $reply['error']);
                $this->lastRetryable = true; // الجهاز مطفأ أو نائم أو Ollama متوقف

                return ['success' => false, 'error' => 'تعذّر الوصول إلى النموذج المحلي: ' . mb_substr($reply['error'], 0, 300)];
            }

            return $this->interpretLocalReply((int) $reply['status'], (string) $reply['body'], $cfg);
        }

        try {
            $request = Http::acceptJson()->timeout($cfg['timeout'] ?: 600)->connectTimeout(10);
            if (! empty($cfg['api_key'])) {
                $request = $request->withToken($cfg['api_key']);
            }
            $response = $request->post(rtrim($cfg['base_url'], '/') . '/chat/completions', $payload);
        } catch (\Exception $e) {
            Log::error('Local AI connection error: ' . $e->getMessage());
            $this->lastRetryable = true; // الجهاز مطفأ أو الشبكة منقطعة أو انتهت المهلة

            return ['success' => false, 'error' => 'تعذّر الاتصال بالنموذج المحلي: ' . mb_substr($e->getMessage(), 0, 200)];
        }

        return $this->interpretLocalReply($response->status(), $response->body(), $cfg);
    }

    /** يفسّر جواب chat/completions (حالة HTTP وجسمه) إلى نص وتوكنات، أو خطأ واضح */
    private function interpretLocalReply(int $status, string $body, array $cfg): array
    {
        $json = json_decode($body, true);
        $json = is_array($json) ? $json : [];
        $model = $cfg['model'];

        if ($status < 200 || $status >= 300) {
            Log::error('Local AI error: ' . mb_substr($body, 0, 1000));
            $this->lastRetryable = $status === 429 || $status >= 500 || $status === 0;
            $message = (string) (data_get($json, 'error.message') ?? (is_string($json['error'] ?? null) ? $json['error'] : ''));
            // Ollama يرفض المدخل الأطول من num_ctx (الكتاب المدموج مثلًا) بدل قصّه
            if (str_contains(strtolower($message), 'context length')) {
                $this->lastRetryable = false;

                return ['success' => false, 'error' => "النص أطول من سياق النموذج المحلي ({$cfg['context']} توكن). "
                    . 'اختر Gemini للمهام على الكتاب كاملًا (معلومات الكتاب، دليل القراءة، الجمهور، مقال الكتاب)، أو عالج كل فصل وحده.'];
            }

            return ['success' => false, 'error' => $status === 404
                ? "النموذج {$model} غير موجود على الجهاز المحلي؛ تحقق من LOCAL_AI_MODEL"
                : 'خطأ من النموذج المحلي (' . $status . '): ' . mb_substr($message, 0, 200)];
        }

        $input = (int) data_get($json, 'usage.prompt_tokens');
        $output = (int) data_get($json, 'usage.completion_tokens');
        $this->usage['input'] += $input;
        $this->usage['output'] += $output;
        Log::info('Local AI usage', ['model' => $model, 'input_tokens' => $input, 'output_tokens' => $output]);

        // المدخل الأطول من سياق النموذج يُقص بصمت: نرفض الناتج بدل حفظ ملخص لجزء من الفصل
        $context = (int) ($cfg['context'] ?? 0);
        if ($context > 0 && $input + $output >= $context - 16) {
            return ['success' => false, 'error' => "النص أطول من سياق النموذج المحلي ({$context} توكن) — قسّم الفصل أو كبّر num_ctx"];
        }
        if (data_get($json, 'choices.0.finish_reason') === 'length') {
            return ['success' => false, 'truncated' => true, 'error' => 'النص الناتج تجاوز الحد الأقصى للنموذج المحلي (LOCAL_AI_MAX_TOKENS)'];
        }

        // بعض النماذج تضع تفكيرها بين <think> في النص نفسه
        $text = trim(preg_replace('/<think>.*?<\/think>/su', '', (string) data_get($json, 'choices.0.message.content')));

        return $text === ''
            ? ['success' => false, 'error' => 'لم يُرجع النموذج المحلي أي نص']
            : ['success' => true, 'text' => $text];
    }

    /**
     * Call Claude (Anthropic Messages API) through the official PHP SDK
     */
    private function callClaudeAPI(string $prompt): array
    {
        $apiKey = config('services.anthropic.api_key');
        if (empty($apiKey)) {
            return ['success' => false, 'error' => 'مفتاح Claude غير مضبوط (ANTHROPIC_API_KEY)'];
        }

        $model = config('services.anthropic.model');

        // نماذج تدعم التحويل التلقائي عند الرفض (server-side fallbacks)
        $fallbackModels = ['claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5', 'claude-fable-5-2', 'claude-fable-5-1'];
        $useFallback = in_array($model, $fallbackModels, true);

        try {
            $client = new AnthropicClient(apiKey: $apiKey);

            $message = $client->beta->messages->create(
                maxTokens: $this->chat['max'] ?? config('services.anthropic.max_tokens'),
                messages: $this->chat
                    ? array_map(fn ($m) => ['role' => $m['role'], 'content' => $this->cleanText($m['content'])], $this->chat['messages'])
                    : [['role' => 'user', 'content' => $this->cleanText($prompt)]],
                // تعليمات المحادثة ثابتة لكل كتاب: تُخزَّن مؤقتًا فتُحتسب الأسئلة التالية بسعر أقل
                system: $this->chat ? [['type' => 'text', 'text' => $this->chat['system'], 'cache_control' => ['type' => 'ephemeral']]] : null,
                model: $model,
                // الترجمة: جهد منخفض (لا تحتاج تفكيرًا طويلًا)
                outputConfig: ['effort' => $this->lowThinking ? 'low' : config('services.anthropic.effort')],
                fallbacks: $useFallback ? 'default' : null,
                betas: $useFallback ? ['server-side-fallback-2026-07-01'] : null,
            );

            Log::info('Claude API usage', [
                'model' => $message->model,
                'stop_reason' => $message->stopReason,
                'input_tokens' => $message->usage->inputTokens,
                'output_tokens' => $message->usage->outputTokens,
            ]);
            $this->usage['input'] += (int) $message->usage->inputTokens;
            $this->usage['output'] += (int) $message->usage->outputTokens;

            if ($message->stopReason === 'refusal') {
                return ['success' => false, 'error' => 'رفض النموذج معالجة هذا النص'];
            }

            // نص مقطوع أسوأ من خطأ واضح: لا نحفظ ترجمة أو تحسينًا ناقصًا (جواب المحادثة يُعرض مقطوعًا)
            if ($message->stopReason === 'max_tokens' && $this->chat) {
                $this->chat['truncated'] = true;
            } elseif ($message->stopReason === 'max_tokens') {
                return ['success' => false, 'error' => 'النص الناتج تجاوز الحد الأقصى (ANTHROPIC_MAX_TOKENS)'];
            }

            $text = '';
            foreach ($message->content as $block) {
                if ($block->type === 'text') {
                    $text .= $block->text;
                }
            }

            return trim($text) === ''
                ? ['success' => false, 'error' => 'لم يُرجع Claude أي نص']
                : ['success' => true, 'text' => $text];

        } catch (AuthenticationException $e) {
            Log::error('Claude API authentication failed: ' . $e->getMessage());
            return ['success' => false, 'error' => 'مفتاح Claude غير صالح'];
        } catch (EnforcedSpendLimitReachedException | ContractSpendLimitReachedException $e) {
            // يرث من RateLimitException: يجب التقاطه قبله
            Log::error('Claude API spend limit reached: ' . $e->getMessage());
            return ['success' => false, 'error' => 'بلغ حساب Claude حد الإنفاق الشهري — ارفعه من Claude Console'];
        } catch (PaymentRequiredException $e) {
            Log::error('Claude API billing error: ' . $e->getMessage());
            return ['success' => false, 'error' => 'رصيد حساب Claude غير كافٍ'];
        } catch (RateLimitException $e) {
            Log::warning('Claude API rate limited: ' . $e->getMessage());
            $this->lastRetryable = true;
            return ['success' => false, 'error' => 'تجاوزت حد الطلبات لدى Claude، أعد المحاولة بعد قليل'];
        } catch (APIStatusException $e) {
            Log::error("Claude API error {$e->status}: " . $e->getMessage());
            $this->lastRetryable = $e->status >= 500; // 500/529 (مزدحم): مؤقت
            return ['success' => false, 'error' => "خطأ من Claude ({$e->status})"];
        } catch (APIConnectionException $e) {
            Log::error('Claude API connection error: ' . $e->getMessage());
            $this->lastRetryable = true;
            return ['success' => false, 'error' => 'تعذّر الاتصال بـ Claude'];
        } catch (\Throwable $e) {
            Log::error('Claude API exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'خطأ غير متوقع: ' . $e->getMessage()];
        }
    }

    /**
     * Call Gemini API
     */
    private function callGeminiAPI($prompt)
    {
        try {
            // Clean the prompt before sending
            $cleanPrompt = $this->cleanText($prompt);
            
            $model = config('services.gemini.model');

            $generationConfig = [
                'temperature' => 0.7,
                'maxOutputTokens' => $this->chat['max'] ?? 16000,
            ];
            $contents = $this->chat
                ? array_map(fn ($m) => ['role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => [['text' => $this->cleanText($m['content'])]]], $this->chat['messages'])
                : [['parts' => [['text' => $cleanPrompt]]]];
            $extra = $this->chat ? ['systemInstruction' => ['parts' => [['text' => $this->chat['system']]]]] : [];
            // الترجمة لا تحتاج "تفكيرًا" طويلًا: كان نحو 75% من تكلفتها توكنات تفكير
            if ($this->lowThinking) {
                $generationConfig['thinkingConfig'] = ['thinkingLevel' => 'low'];
            }
            $send = fn (array $config) => Http::withHeaders([
                'Content-Type' => 'application/json',
                'X-goog-api-key' => $this->apiKey
            ])->timeout($this->chat ? 90 : 300)->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'contents' => $contents,
                'generationConfig' => $config,
            ] + $extra);

            $response = $send($generationConfig);
            // نموذج لا يقبل ضبط التفكير: نعيد الطلب بدونه بدل أن تفشل الترجمة
            if ($response->status() === 400 && isset($generationConfig['thinkingConfig'])
                && str_contains(strtolower((string) $response->json('error.message')), 'think')) {
                Log::warning('Gemini rejected thinkingConfig; retrying without it', ['model' => $model]);
                unset($generationConfig['thinkingConfig']);
                $response = $send($generationConfig);
            }

            if (! $response->successful()) {
                Log::error('Gemini API Error: ' . $response->body());
                $this->lastRetryable = $response->status() === 429 || $response->status() >= 500;
                return ['success' => false, 'error' => match ($response->status()) {
                    402 => 'رصيد Gemini نفد — اشحنه من AI Studio',
                    404 => "النموذج {$model} غير متاح؛ غيّر GEMINI_MODEL",
                    429 => 'تجاوزت حد الطلبات لدى Gemini، أعد المحاولة بعد قليل',
                    default => 'خطأ من Gemini (' . $response->status() . '): ' . mb_substr($response->json('error.message') ?? '', 0, 200),
                }];
            }

            Log::info('Gemini API usage', ['model' => $model] + (array) $response->json('usageMetadata'));
            // توكنات التفكير تُحتسب مخرجات في الفوترة
            $this->usage['input'] += (int) $response->json('usageMetadata.promptTokenCount');
            $this->usage['output'] += (int) $response->json('usageMetadata.candidatesTokenCount') + (int) $response->json('usageMetadata.thoughtsTokenCount');

            if ($block = $response->json('promptFeedback.blockReason')) {
                return ['success' => false, 'error' => "حجب Gemini هذا النص (السبب: {$block}) — جرّب Claude"];
            }

            $candidate = $response->json('candidates.0');
            if (($candidate['finishReason'] ?? null) === 'MAX_TOKENS' && $this->chat) {
                $this->chat['truncated'] = true;
            } elseif (($candidate['finishReason'] ?? null) === 'MAX_TOKENS') {
                return ['success' => false, 'error' => 'النص الناتج تجاوز الحد الأقصى — اختر "ملفات متعددة" لمعالجة كل فصل وحده'];
            }

            // النماذج الحديثة قد تبدأ الرد بأجزاء "تفكير": نأخذ النص فقط
            $text = collect($candidate['content']['parts'] ?? [])
                ->reject(fn ($p) => $p['thought'] ?? false)
                ->pluck('text')
                ->implode('');

            return trim($text) === ''
                ? ['success' => false, 'error' => 'لم يُرجع Gemini أي نص']
                : ['success' => true, 'text' => $text];
            
        } catch (\Exception $e) {
            Log::error('Gemini API Exception: ' . $e->getMessage());
            $this->lastRetryable = true; // انقطاع أو مهلة
            return ['success' => false, 'error' => 'خطأ في الاتصال: ' . $e->getMessage()];
        }
    }
    
    /**
     * Save processing results to database
     */
    private function saveResults($processedText, $processingOptions, $targetLanguage, $bookId, $originalFile)
    {
        if ($this->captured !== null) {
            foreach ((array) $processingOptions as $option) {
                $this->captured[] = ['type' => $option, 'language' => $targetLanguage, 'text' => $processedText];
            }

            return;
        }

        Log::info('=== SAVE RESULTS START ===', [
            'book_id' => $bookId,
            'processing_options' => $processingOptions,
            'target_language' => $targetLanguage,
            'original_file' => $originalFile,
            'processed_text_length' => strlen($processedText)
        ]);
        
        // تحقق من وجود سجل في books_info وإنشاؤه تلقائياً إذا لم يوجد
        $this->ensureBookInfoExists($bookId, $originalFile, $processedText, $targetLanguage);
        
        // استخراج العنوان من النص المعالج
        $title = $this->extractTitleFromProcessedText($processedText);
        
        // تنظيف النص من كلمات "العنوان:" و "الملخص:" و "النص:"
        $cleanedText = $this->cleanProcessedText($processedText);
        
        foreach ($processingOptions as $option) {
            Log::info('Processing option', [
                'option' => $option,
                'book_id' => $bookId
            ]);
            
            switch ($option) {
                case 'enhance':
                    Log::info('Creating EnhancedText record');
                    EnhancedText::create([
                        'book_id' => $bookId,
                        'original_file' => $originalFile,
                        'title' => $title,
                        'enhanced_text' => $cleanedText,
                        'target_language' => $targetLanguage,
                    ]);
                    Log::info('EnhancedText created successfully');
                    
                    // Save processed text as file
                    $this->saveProcessedTextFile($cleanedText, $bookId, $originalFile, 'enhance', $targetLanguage);
                    break;
                    
                case 'translate':
                    Log::info('Creating TranslatedText record');
                    TranslatedText::create([
                        'book_id' => $bookId,
                        'original_file' => $originalFile,
                        'title' => $title,
                        'translated_text' => $cleanedText,
                        'source_language' => 'auto', // Will be detected
                        'target_language' => $targetLanguage,
                    ]);
                    Log::info('TranslatedText created successfully');
                    
                    // Save processed text as file
                    $this->saveProcessedTextFile($cleanedText, $bookId, $originalFile, 'translate', $targetLanguage);
                    break;
                    
                case 'summarize':
                    Log::info('Creating SummarizedText record');
                    SummarizedText::create([
                        'book_id' => $bookId,
                        'original_file' => $originalFile,
                        'title' => $title,
                        'summarized_text' => $cleanedText,
                        'target_language' => $targetLanguage,
                        'summary_length' => 'medium',
                        'processing_date' => now(),
                    ]);
                    Log::info('SummarizedText created successfully');
                    
                    // Save processed text as file
                    $this->saveProcessedTextFile($cleanedText, $bookId, $originalFile, 'summarize', $targetLanguage);
                    break;
                    

                    
                case 'improve_format':
                case 'improve_formatting': // Fallback for old requests
                    Log::info('Creating FormattingImprovedText record');
                    FormattingImprovedText::create([
                        'book_id' => $bookId,
                        'original_file' => $originalFile,
                        'title' => $title,
                        'improved_text' => $cleanedText,
                        'target_language' => $targetLanguage,
                    ]);
                    Log::info('FormattingImprovedText created successfully');
                    
                    // Save processed text as file
                    $this->saveProcessedTextFile($cleanedText, $bookId, $originalFile, 'improve_format', $targetLanguage);
                    break;
                    
                case 'extract_info':
                    Log::info('Starting book info extraction');
                    // Extract book info from processed text
                    $this->extractBookInfo($processedText, $bookId, $targetLanguage);
                    Log::info('Book info extraction completed');
                    
                    // Also save the processed text as a file
                    Log::info('Saving extracted book info as text file');
                    $this->saveProcessedTextFile($processedText, $bookId, $originalFile, 'extract_info', $targetLanguage);
                    Log::info('Book info text file saved');
                    break;
                    
                case 'blog_article':
                    Log::info('Creating BlogArticle record');
                    
                    try {
                        // سطر "الكلمات المفتاحية: ..." الذي يكتبه النموذج في آخر المقال: يُحفظ ويُحذف من نصه
                        $modelKeywords = '';
                        if (preg_match('/\n\s*\**\s*(?:الكلمات المفتاحية|Keywords)\s*\**\s*[:：]\s*\**\s*(.+?)\s*$/u', "\n" . $cleanedText, $kw)) {
                            $modelKeywords = trim(str_replace('**', '', $kw[1]));
                            $cleanedText = rtrim(preg_replace('/\n\s*\**\s*(?:الكلمات المفتاحية|Keywords)\s*\**\s*[:：].*$/u', '', "\n" . $cleanedText));
                            $cleanedText = ltrim($cleanedText, "\n");
                        }

                        // عدد الكلمات: str_word_count لا يعدّ الكلمات العربية
                        $wordCount = count(preg_split('/\s+/u', trim(strip_tags($cleanedText)), -1, PREG_SPLIT_NO_EMPTY));

                        // الكلمات المفتاحية: من النموذج، وإلا الاستخراج التلقائي القديم
                        $seoKeywords = $modelKeywords !== '' ? mb_substr($modelKeywords, 0, 250) : $this->extractSeoKeywords($cleanedText);
                        
                        // Extract title from the processed text (before cleaning)
                        $extractedTitle = $this->extractTitleFromProcessedText($processedText);
                        
                        // Use extracted title if it's not empty and not default
                        if (!empty($extractedTitle) && $extractedTitle !== 'نص معالج') {
                            $title = $extractedTitle;
                        }
                        
                        // If still empty, try to extract from first line of cleaned text
                        if (empty($title) || $title === 'نص معالج') {
                            $lines = explode("\n", $cleanedText);
                            foreach ($lines as $line) {
                                $line = trim($line);
                                if (!empty($line) && strlen($line) < 150) {
                                    $title = $line;
                                    break;
                                }
                            }
                        }
                        
                        // Final fallback
                        if (empty($title) || $title === 'نص معالج') {
                            $title = 'مقال مدونة';
                        }
                        
                        Log::info('Title extraction result', [
                            'extracted_title' => $extractedTitle,
                            'final_title' => $title
                        ]);
                        
                        // Check if blog article already exists for this book, file, and language
                        $existingBlogArticle = \App\Models\BlogArticle::where([
                            'book_id' => $bookId,
                            'original_file' => $originalFile,
                            'target_language' => $targetLanguage
                        ])->first();
                        
                        if ($existingBlogArticle) {
                            Log::info('BlogArticle already exists, updating existing record', [
                                'existing_id' => $existingBlogArticle->id,
                                'book_id' => $bookId,
                                'original_file' => $originalFile
                            ]);
                            
                            // Update existing blog article
                            $existingBlogArticle->update([
                                'title' => $title,
                                'article_content' => $cleanedText,
                                'word_count' => $wordCount,
                                'seo_keywords' => $seoKeywords,
                                'processing_date' => now(),
                            ]);
                            
                            $blogArticle = $existingBlogArticle;
                            
                            Log::info('BlogArticle updated successfully', [
                                'blog_article_id' => $blogArticle->id,
                                'title' => $title,
                                'word_count' => $wordCount
                            ]);
                        } else {
                            Log::info('Creating new BlogArticle record');
                            
                            // Create new BlogArticle record
                            $blogArticle = \App\Models\BlogArticle::create([
                                'book_id' => $bookId,
                                'original_file' => $originalFile,
                                'title' => $title,
                                'article_content' => $cleanedText,
                                'target_language' => $targetLanguage,
                                'article_type' => 'blog',
                                'word_count' => $wordCount,
                                'seo_keywords' => $seoKeywords,
                                'status' => 'draft',
                                'processing_date' => now(),
                            ]);
                            
                            Log::info('BlogArticle created successfully', [
                                'blog_article_id' => $blogArticle->id,
                                'title' => $title,
                                'word_count' => $wordCount,
                                'seo_keywords_count' => count(explode(',', $seoKeywords))
                            ]);
                        }
                        
                        // Also save as text file for backup
                        $this->saveProcessedTextFile($cleanedText, $bookId, $originalFile, 'blog_article', $targetLanguage);
                        Log::info('Blog article text file saved');
                        
                    } catch (\Exception $e) {
                        Log::error('Error creating/updating BlogArticle: ' . $e->getMessage(), [
                            'book_id' => $bookId,
                            'original_file' => $originalFile,
                            'error' => $e->getMessage()
                        ]);
                        
                        // Still save as text file even if database save fails
                        $this->saveProcessedTextFile($cleanedText, $bookId, $originalFile, 'blog_article', $targetLanguage);
                        Log::info('Blog article text file saved as backup');
                    }
                    break;

                // سلسلة تغريدات، دليل القراءة، لمن هذا الكتاب، المصطلحات: واحد لكل (ملف، لغة، نوع)
                case 'x_thread':
                case 'reading_guide':
                case 'audience':
                case 'glossary':
                    $this->saveExtra($option, $processedText, $cleanedText, $title, $bookId, $originalFile, $targetLanguage);
                    $this->saveProcessedTextFile($cleanedText, $bookId, $originalFile, $option, $targetLanguage);
                    break;
            }
        }
        
        Log::info('=== SAVE RESULTS COMPLETED ===', [
            'book_id' => $bookId,
            'processing_options' => $processingOptions
        ]);
    }
    
    /** يحفظ مخرجات الأنواع الإضافية في book_extras (السلسلة تُفصل تغريدات) */
    private function saveExtra(string $type, string $processedText, string $cleanedText, ?string $title, $bookId, $originalFile, $targetLanguage): void
    {
        $data = null;
        $content = $cleanedText;

        if ($type === 'x_thread') {
            $thread = \App\Models\BookExtra::parseThread($processedText);
            if ($thread['tweets'] === []) {
                throw new \RuntimeException(__('The thread could not be read from the model output.'));
            }
            $data = ['tweets' => $thread['tweets']];
            // تغريدة لكل فصل: أرقام الفصول من روابطها ({link:3})، لوصف السلسلة وربط كل تغريدة بصفحة فصلها
            preg_match_all('/\{link:(\d+)\}/u', implode("\n", $thread['tweets']), $linked);
            if ($linked[1]) {
                $data += ['mode' => 'per_chapter', 'chapters' => array_values(array_unique(array_map('intval', $linked[1])))];
            }
            $title = $thread['title'] ?: $title;
            $content = implode("

", $thread['tweets']);
        } else {
            // سطر "العنوان: ..." يُحفظ عنوانًا لا جزءًا من النص
            $content = trim(preg_replace('/^\s*\**\s*(?:العنوان|Title)\s*\**\s*[:：].*$/mu', '', $content, 1));
        }

        \App\Models\BookExtra::updateOrCreate(
            ['book_id' => $bookId, 'original_file' => $originalFile, 'language' => $targetLanguage, 'type' => $type],
            ['title' => mb_substr(trim((string) $title), 0, 500), 'content' => $content, 'data' => $data]
        );

        Log::info('Book extra saved', ['type' => $type, 'book_id' => $bookId, 'file' => $originalFile, 'tweets' => $data ? count($data['tweets']) : null]);
    }

    /**
     * استخراج العنوان من النص المعالج
     */
    private function extractTitleFromProcessedText(string $processedText): string
    {
        // البحث عن العنوان في بداية النص
        $lines = explode("\n", $processedText);
        
        foreach ($lines as $line) {
            $line = trim($line);
            
            // البحث عن العنوان بعد "العنوان:" أو "Title:"
            if (preg_match('/^(العنوان|Title):\s*(.+)$/i', $line, $matches)) {
                return trim($matches[2]);
            }
            
            // البحث عن العنوان في السطر الأول إذا كان قصيراً (أقل من 100 حرف)
            if (strlen($line) > 0 && strlen($line) < 100 && !preg_match('/^(النص|Text|الملخص|Summary):/i', $line)) {
                return $line;
            }
        }
        
        // البحث عن العنوان في المقالات (السطر الأول الذي لا يحتوي على كلمات مفتاحية)
        $firstNonEmptyLine = null;
        foreach ($lines as $line) {
            $line = trim($line);
            if (!empty($line)) {
                $firstNonEmptyLine = $line;
                break;
            }
        }
        
        if ($firstNonEmptyLine) {
            // إذا كان السطر الأول قصيراً ولا يحتوي على كلمات مفتاحية، فهو العنوان
            if (strlen($firstNonEmptyLine) < 150 && 
                !preg_match('/^(مقدمة|introduction|عنوان|title|الكتاب|book|المؤلف|author|سنة|year|الناشر|publisher|عدد|pages|التصنيف|category|الملخص|summary|النص|text|الفصل|chapter|\*\*|#|##|###)/i', $firstNonEmptyLine)) {
                return $firstNonEmptyLine;
            }
        }
        
        // إذا لم يتم العثور على عنوان، استخدم اسم الملف الأصلي
        return 'نص معالج';
    }
    
    /**
     * تنظيف النص من كلمات "العنوان:" و "الملخص:" و "النص:"
     */
    private function cleanProcessedText(string $processedText): string
    {
        $lines = explode("\n", $processedText);
        $cleanedLines = [];
        $skipNextLine = false;
        
        foreach ($lines as $line) {
            $trimmedLine = trim($line);
            
            // تخطي السطور التي تحتوي على "العنوان:" أو "Title:"
            if (preg_match('/^(العنوان|Title):\s*(.+)$/i', $trimmedLine)) {
                continue;
            }
            
            // تخطي السطور التي تحتوي على "الملخص:" أو "Summary:" أو "النص:" أو "Text:"
            if (preg_match('/^(الملخص|Summary|النص|Text):\s*(.+)$/i', $trimmedLine)) {
                // إضافة المحتوى بعد النقطتين إذا كان موجوداً
                if (preg_match('/^(الملخص|Summary|النص|Text):\s*(.+)$/i', $trimmedLine, $matches)) {
                    $cleanedLines[] = trim($matches[2]);
                }
                continue;
            }
            
            // تنظيف المقالات من العناوين المكررة في البداية
            if (preg_match('/^(مقدمة|introduction|عنوان|title|الكتاب|book|المؤلف|author|سنة|year|الناشر|publisher|عدد|pages|التصنيف|category|الملخص|summary|النص|text|الفصل|chapter|\*\*|#|##|###)/i', $trimmedLine)) {
                continue;
            }
            
            // إضافة السطر إذا لم يكن فارغاً
            if (!empty($trimmedLine)) {
                $cleanedLines[] = $trimmedLine;
            }
        }
        
        return implode("\n", $cleanedLines);
    }
    
    /**
     * Extract book information from processed text
     */
    private function extractBookInfo($processedText, $bookId, $language)
    {
        Log::info('=== EXTRACT BOOK INFO START ===', [
            'book_id' => $bookId,
            'language' => $language,
            'processed_text_length' => strlen($processedText)
        ]);
        
        // Get extraction prompt from database
        $extractionPrompt = '';
        $prompt = AiPrompt::active()
            ->byType('extract_info')
            ->first();
            
        Log::info('Prompt lookup result', [
            'prompt_found' => $prompt ? true : false,
            'prompt_id' => $prompt ? $prompt->id : null,
            'prompt_type' => $prompt ? $prompt->prompt_type : null
        ]);
            
        if ($prompt) {
            // Replace placeholders in the prompt
            $extractionPrompt = str_replace(
                ['{language}', '{text}'],
                // mb_substr: substr كان يقطع الحرف العربي في منتصفه
                [$language, mb_substr($processedText, 0, 2000)],
                $prompt->prompt_text
            );
            $extractionPrompt = \App\Support\CopyrightRules::fill(
                $extractionPrompt, 'extract_info', Book::find($bookId), $prompt->language === 'arabic' ? 'arabic' : 'english'
            );
            
            Log::info('Using database prompt', [
                'prompt_length' => strlen($extractionPrompt)
            ]);
        } else {
            // Fallback prompt if not found in database
            $extractionPrompt = "أنت متخصص في استخراج معلومات الكتب. مهمتك إنشاء معلومات الكتاب من النص التالي:\n\n";
            $extractionPrompt .= "المعلومات المطلوبة:\n";
            $extractionPrompt .= "- عنوان الكتاب\n";
            $extractionPrompt .= "- اسم المؤلف\n";
            $extractionPrompt .= "- ملخص مختصر في حدود 200 كلمة\n\n";
            $extractionPrompt .= "تعليمات الاستخراج:\n";
            $extractionPrompt .= "- أنشئ جميع معلومات الكتاب باللغة " . $language . " بما في ذلك عنوان الكتاب واسم المؤلف\n";
            $extractionPrompt .= "- إذا لم تجد معلومة، اكتب \"غير محدد\" أو ما يقابلها باللغة المحددة\n";
            $extractionPrompt .= "- اكتب المعلومات مباشرة باللغة المطلوبة\n";
            $extractionPrompt .= "- اكتب ملخصاً مكتملاً ومفيداً دون انقطاع أو عبارات مثل \"بقية الملخص غير متوفرة\" أو \"يمكن استنتاج\"\n";
            $extractionPrompt .= "- تأكد من أن الملخص ينتهي بجملة مكتملة ومنطقية\n";
            $extractionPrompt .= "- لا تستخدم علامات الحذف (...) في نهاية الملخص\n\n";
            $extractionPrompt .= "النص المراد استخراج المعلومات منه:\n" . substr($processedText, 0, 2000) . "\n\n";
            $extractionPrompt .= "التنسيق المطلوب:\n";
            $extractionPrompt .= "اكتب العنوان مباشرة في السطر الأول\n";
            $extractionPrompt .= "اكتب اسم المؤلف في السطر الثاني\n";
            $extractionPrompt .= "اكتب الملخص في السطر الثالث وما بعده\n\n";
            $extractionPrompt .= "مثال:\n";
            $extractionPrompt .= "عنوان الكتاب هنا\n";
            $extractionPrompt .= "اسم المؤلف هنا\n";
            $extractionPrompt .= "ملخص الكتاب هنا...\n";
            
            Log::info('Using fallback prompt', [
                'prompt_length' => strlen($extractionPrompt)
            ]);
        }
        
        // ما نعرفه مسبقًا عن الكتاب (أدخله الرافع، أو سبق استخراجه): يُعطى للنموذج ليكتبه باللغة
        // المطلوبة، ويُستعمل بدل "غير محدد" إن لم يجده النموذج في المقطع المرسل
        $known = $this->knownBookInfo($bookId, $language);
        $title = $author = $summary = '';
        if ($known['title'] !== '' || $known['author'] !== '') {
            $extractionPrompt .= "\n\nKnown details of this book, entered by the uploader (reliable — use them even if the excerpt does not show them):\n"
                . ($known['title'] !== '' ? "Title: {$known['title']}\n" : '')
                . ($known['subtitle'] !== '' ? "Subtitle: {$known['subtitle']}\n" : '')
                . ($known['author'] !== '' ? "Author: {$known['author']}\n" : '')
                . "Write the title and the author's name in {$language} (the usual translation or transliteration). "
                . ($known['subtitle'] !== '' ? 'The first line is the main title only, without the subtitle. ' : '')
                . "Keep the required format: title on the first line, author on the second, then the summary.";
        }

        try {
            Log::info('Calling AI API for book info extraction');
            // معلومات مترجمة جاهزة بالتنسيق نفسه (عنوان، مؤلف، ملخص): لا حاجة لطلب ثانٍ
            $response = $this->preformattedInfo
                ? ['success' => true, 'text' => $processedText]
                : $this->callAiModel($extractionPrompt);
            
            if ($response['success']) {
                $extractedText = $response['text'];
                
                Log::info('AI API response received', [
                    'response_length' => strlen($extractedText),
                    'response_sample' => substr($extractedText, 0, 200)
                ]);
                
                // أسطر غير فارغة، بلا تنسيق Markdown ولا تسميات مثل "العنوان:" / "Author:"
                $lines = array_values(array_filter(array_map(
                    fn ($l) => trim(preg_replace('/^\s*(?:#{1,6}\s*|\*\*|__)?\s*(?:العنوان|عنوان الكتاب|المؤلف|اسم المؤلف|الملخص|Title|Author|Summary)\s*[:：]\s*/iu', '', str_replace(['**', '__'], '', $l))),
                    explode("\n", $extractedText)
                ), fn ($l) => $l !== ''));

                $title = '';
                $author = '';
                $summary = '';

                // New format: title on first line, author on second line, summary on third line onwards
                // (سطران فقط = عنوان ومؤلف بلا ملخص)
                if (count($lines) >= 2) {
                    // First line is title
                    $title = trim($lines[0]);
                    if (!empty($title)) {
                        Log::info('Extracted title from first line', ['title' => $title]);
                    }

                    // Second line is author
                    $author = trim($lines[1]);
                    if (!empty($author)) {
                        Log::info('Extracted author from second line', ['author' => $author]);
                    }
                    
                    // Third line onwards is summary
                    $summaryLines = array_slice($lines, 2);
                    $summary = implode("\n", $summaryLines);
                    if (!empty($summary)) {
                        Log::info('Extracted summary from remaining lines', ['summary_length' => strlen($summary)]);
                    }
                } else {
                    // Fallback to old format detection
                    foreach ($lines as $line) {
                        $line = trim($line);
                        if (empty($line)) continue;
                        
                        // Extract title - support multiple languages and formats
                        if (strpos($line, 'العنوان:') !== false || strpos($line, 'Title:') !== false) {
                            $title = trim(str_replace(['العنوان:', 'Title:'], '', $line));
                            // Remove brackets if present
                            $title = trim($title, '[]');
                            Log::info('Extracted title (fallback)', ['title' => $title]);
                        }
                        // Extract author - support multiple languages and formats
                        elseif (strpos($line, 'المؤلف:') !== false || strpos($line, 'Author:') !== false) {
                            $author = trim(str_replace(['المؤلف:', 'Author:'], '', $line));
                            // Remove brackets if present
                            $author = trim($author, '[]');
                            Log::info('Extracted author (fallback)', ['author' => $author]);
                        }
                        // Extract summary - support multiple languages and formats
                        elseif (strpos($line, 'الملخص:') !== false || strpos($line, 'Summary:') !== false) {
                            $summary = trim(str_replace(['الملخص:', 'Summary:'], '', $line));
                            // Remove brackets if present
                            $summary = trim($summary, '[]');
                            Log::info('Extracted summary (fallback)', ['summary_length' => strlen($summary)]);
                        }
                    }
                }
                
                // If AI extraction failed, try manual extraction — فقط إن لم نعرف شيئًا عن الكتاب؛
                // فالتخمين من نص فصل أسوأ من العنوان والمؤلف المعروفين
                if (empty($title) && empty($author) && $known['title'] === '' && $known['author'] === '') {
                    Log::info('AI extraction failed, trying manual extraction');
                    $this->manualExtractBookInfo($processedText, $title, $author, $summary);
                }
                
            } else {
                Log::warning('AI API failed, using manual extraction', [
                    'error' => $response['error']
                ]);
                // Fallback to manual extraction
                $this->manualExtractBookInfo($processedText, $title, $author, $summary);
            }
            
        } catch (\Exception $e) {
            Log::error('AI extraction failed, using manual extraction: ' . $e->getMessage());
            $this->manualExtractBookInfo($processedText, $title, $author, $summary);
        }
        
        // العنوان والمؤلف الموجودان بهذه اللغة يبقيان كما هما (قد يكون المدير عدّلهما يدويًا وفصل
        // العنوان الفرعي)؛ الاستخراج يملؤهما فقط حين لا يوجدان. و"غير محدد" لا يحل محل قيمة معروفة.
        if ($known['current_title'] !== '') {
            $title = $known['current_title'];
        } elseif ($this->isPlaceholder($title)) {
            $title = $known['title'];
        }
        if ($known['current_author'] !== '') {
            $author = $known['current_author'];
        } elseif ($this->isPlaceholder($author)) {
            $author = $known['author'];
        }
        if (trim((string) $summary) === '' && $known['current_summary'] !== '') {
            $summary = $known['current_summary'];
        }

        // Clean and truncate fields to fit database constraints
        $title = !empty($title) ? $this->cleanText(mb_substr($title, 0, 500)) : '';
        $author = !empty($author) ? $this->cleanText(mb_substr($author, 0, 500)) : '';
        $summary = !empty($summary) ? $this->cleanText($summary) : ''; // إزالة قطع النص - تنظيف النص فقط دون قطعه
        
        // تنظيف الملخص من عبارات الانقطاع
        if (!empty($summary)) {
            $summary = preg_replace('/\.{3,}$/', '', $summary);
            $summary = preg_replace('/\s*\(بقية الملخص غير متوفرة.*?\)/', '', $summary);
            $summary = preg_replace('/\s*\(.*?يمكن استنتاج.*?\)/', '', $summary);
            $summary = preg_replace('/\s*\(.*?غير متوفرة.*?\)/', '', $summary);
            $summary = trim($summary);
        }
        
        Log::info('Final extracted data', [
            'title' => $title,
            'author' => $author,
            'summary_length' => strlen($summary),
            'has_title' => !empty($title),
            'has_author' => !empty($author)
        ]);
        
        if (!empty($title) || !empty($author)) {
            try {
                // Set default values for required fields based on language
                if ($language === 'English') {
                    $title = !empty($title) ? $title : 'Undefined Title';
                    $author = !empty($author) ? $author : 'Undefined Author';
                } else {
                    $title = !empty($title) ? $title : 'عنوان غير محدد';
                    $author = !empty($author) ? $author : 'مؤلف غير محدد';
                }
                
                Log::info('Creating BookInfo record', [
                    'book_id' => $bookId,
                    'title' => $title,
                    'author' => $author,
                    'language' => $language
                ]);
                
                $bookInfo = BookInfo::updateOrCreate(
                    [
                        'book_id' => $bookId,
                        'language' => $language
                    ],
                    [
                        'title' => $title,
                        'author' => $author,
                        'book_summary' => $summary,
                    ]
                );
                
                Log::info('BookInfo created/updated successfully', [
                    'book_info_id' => $bookInfo->id,
                    'book_id' => $bookInfo->book_id,
                    'was_created' => $bookInfo->wasRecentlyCreated
                ]);
                

                
            } catch (\Exception $e) {
                Log::error('Error creating BookInfo: ' . $e->getMessage(), [
                    'book_id' => $bookId,
                    'title' => $title,
                    'author' => $author,
                    'summary' => $summary,
                    'language' => $language
                ]);
            }
        } else {
            Log::warning('No book info extracted - missing required fields');
        }
        
        Log::info('=== EXTRACT BOOK INFO COMPLETED ===');
    }
    
    /**
     * معلومات الكتاب المعروفة: بلغة الطلب (current_*) إن وُجدت وكانت حقيقية،
     * وأفضل عنوان ومؤلف معروفين بأي لغة، بدءًا بلغة الكتاب الأصلية (title / author)
     */
    private function knownBookInfo($bookId, string $language): array
    {
        $known = ['title' => '', 'subtitle' => '', 'author' => '', 'current_title' => '', 'current_author' => '', 'current_summary' => ''];
        $book = Book::with('bookInfos')->find($bookId);
        if (! $book) {
            return $known;
        }

        $own = app(\App\Services\BookSiteService::class)->normalizeLanguage($book->book_language);
        $infos = $book->bookInfos->sortBy(fn ($i) => $i->language === $own ? 0 : 1);

        foreach ($infos as $info) {
            if ($known['title'] === '' && ! $this->isPlaceholder($info->title)) {
                $known['title'] = trim($info->title);
                $known['subtitle'] = trim((string) $info->subtitle);
            }
            if ($known['author'] === '' && ! $this->isPlaceholder($info->author)) {
                $known['author'] = trim($info->author);
            }
        }

        if ($current = $book->bookInfos->firstWhere('language', $language)) {
            // عنوان بأبجدية أخرى (عنوان إنجليزي في السجل العربي) ليس عنوانًا بهذه اللغة: يُترجم
            $detector = app(\App\Services\LanguageDetector::class);
            $known['current_title'] = $this->isPlaceholder($current->title) || ! $detector->matchesScript((string) $current->title, $language)
                ? '' : trim($current->title);
            $known['current_author'] = $this->isPlaceholder($current->author) ? '' : trim($current->author);
            $known['current_summary'] = trim((string) $current->book_summary);
        }

        return $known;
    }

    /** قيمة فارغة أو بديل "غير معروف" يكتبه النموذج حين لا يجد المعلومة */
    private function isPlaceholder(?string $value): bool
    {
        $v = mb_strtolower(trim((string) $value, " \t\n\r\0\x0B.[]()\"'«»"));

        // عناوين آلية من أسماء الملفات ليست عناوين: "Merged files 0001 untitled"، "0003_2"، "book8451_2025…"
        if (preg_match('/^(?:merged[ _]files\b|untitled\b|كتاب بدون عنوان$|book\d+[ _]\d{6,}|0\d{3}(?:[\s_]|$))/u', $v)) {
            return true;
        }

        return $v === '' || (bool) preg_match(
            '/^(?:(?:عنوان|مؤلف|اسم المؤلف)\s+)?(?:غير\s+(?:محدد|معروف|متوفر|مذكور)|مجهول)$|^(?:undefined|unknown|not\s+(?:specified|available|mentioned|found)|n\/?a|none)(?:\s+(?:title|author))?$/u',
            $v
        );
    }

    /**
     * Manual extraction as fallback
     */
    private function manualExtractBookInfo($text, &$title, &$author, &$summary)
    {
        $lines = explode("\n", $text);
        
        foreach ($lines as $lineIndex => $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            // Skip very long lines (likely content, not metadata)
            if (strlen($line) > 200) continue;
            
            // Look for title patterns (first line or labeled)
            if (empty($title)) {
                if ($lineIndex === 0 && strlen($line) < 200) {
                    // First line might be title
                    $title = $line;
                } elseif (
                    strpos($line, 'العنوان') !== false || 
                    strpos($line, 'Title') !== false ||
                    strpos($line, 'اسم الكتاب') !== false ||
                    strpos($line, 'Book Title') !== false
                ) {
                    $title = trim(str_replace(['العنوان:', 'Title:', 'اسم الكتاب:', 'Book Title:'], '', $line));
                }
            }
            
            // Look for author patterns (second line or labeled)
            elseif (empty($author)) {
                if ($lineIndex === 1 && strlen($line) < 200) {
                    // Second line might be author
                    $author = $line;
                } elseif (
                    strpos($line, 'المؤلف') !== false || 
                    strpos($line, 'Author') !== false ||
                    strpos($line, 'كاتب') !== false ||
                    strpos($line, 'Writer') !== false ||
                    strpos($line, 'تأليف') !== false
                ) {
                    $author = trim(str_replace(['المؤلف:', 'Author:', 'كاتب:', 'Writer:', 'تأليف'], '', $line));
                }
            }
            
            // Look for summary patterns (third line onwards or labeled)
            elseif (empty($summary)) {
                if ($lineIndex >= 2) {
                    // Third line onwards might be summary
                    $summary .= $line . "\n";
                } elseif (
                    strpos($line, 'الملخص') !== false || 
                    strpos($line, 'Summary') !== false ||
                    strpos($line, 'نبذة') !== false ||
                    strpos($line, 'Abstract') !== false
                ) {
                    $summary = trim(str_replace(['الملخص:', 'Summary:', 'نبذة:', 'Abstract:'], '', $line));
                }
            }
        }
        
        // If still no info found, try to extract from first few meaningful lines
        if (empty($title) && empty($author)) {
            $firstLines = array_slice($lines, 0, 10);
            foreach ($firstLines as $line) {
                $line = trim($line);
                if (empty($line) || strlen($line) > 150) continue;
                
                // If line looks like a title (not too long, not too short)
                if (strlen($line) > 10 && strlen($line) < 100 && empty($title)) {
                    $title = $line;
                }
                // If line contains author-like patterns
                elseif (strpos($line, 'تأليف') !== false || strpos($line, 'by') !== false) {
                    $author = trim(str_replace(['تأليف', 'by'], '', $line));
                }
            }
        }
        
        // Generate summary if not found - تحسين طريقة إنشاء الملخص
        if (empty($summary) && !empty($text)) {
            // أخذ أول 500 حرف كملخص
            $summaryText = substr($text, 0, 500);
            
            // البحث عن نهاية جملة مناسبة
            $lastPeriod = strrpos($summaryText, '.');
            $lastQuestion = strrpos($summaryText, '؟');
            $lastExclamation = strrpos($summaryText, '!');
            
            $endPositions = array_filter([$lastPeriod, $lastQuestion, $lastExclamation]);
            
            if (!empty($endPositions)) {
                $endPos = max($endPositions);
                $summaryText = substr($summaryText, 0, $endPos + 1);
            }
            
            // إزالة أي نص مقطوع أو غير مكتمل
            $summaryText = trim($summaryText);
            
            // إذا كان النص ينتهي بـ "..." أو يحتوي على كلمات تشير للانقطاع، إزالتها
            $summaryText = preg_replace('/\.{3,}$/', '', $summaryText);
            $summaryText = preg_replace('/\s*\(بقية الملخص غير متوفرة.*?\)/', '', $summaryText);
            $summaryText = preg_replace('/\s*\(.*?يمكن استنتاج.*?\)/', '', $summaryText);
            
            $summary = $summaryText;
        }
    }
    
    /**
     * Log processing history
     */
    private function logProcessingHistory($bookId, $originalFile, $processingOptions, $targetLanguage, $status, $errorMessage = null, $processingTime = null)
    {
        if ($this->captured !== null) {
            return; // مقارنة: لا سجل
        }

        // Convert processing options to valid enum values
        $validProcessingTypes = [];
        foreach ($processingOptions as $option) {
            switch ($option) {
                case 'enhance':
                    $validProcessingTypes[] = 'enhance';
                    break;
                case 'translate':
                    $validProcessingTypes[] = 'translate';
                    break;
                case 'summarize':
                    $validProcessingTypes[] = 'summarize';
                    break;

                case 'improve_format':
                case 'improve_formatting': // Fallback for old requests
                    $validProcessingTypes[] = 'improve_format';
                    break;
                case 'extract_info':
                    $validProcessingTypes[] = 'extract_book_info';
                    break;
                default:
                    // العمود صار نصًا: blog_article و x_thread وغيرها تُسجل بأسمائها
                    $validProcessingTypes[] = $option;
            }
        }
        
        // Use the first processing type for the enum field
        $processingType = !empty($validProcessingTypes) ? $validProcessingTypes[0] : 'enhance';
        
        ProcessingHistory::create([
            'book_id' => $bookId,
            'original_file' => $originalFile,
            'processing_type' => $processingType,
            'target_language' => $targetLanguage,
            'processing_options' => $processingOptions,
            'processing_status' => $status,
            'error_message' => $errorMessage,
            'processing_time_seconds' => $processingTime ? round($processingTime / 1000, 2) : null,
        ]);
    }
    
    /**
     * Get available processing options
     */
    public function getAvailableProcessingOptions()
    {
        return [
            'extract_info' => __('Book Information Extraction'),
            'summarize' => __('Text Summarization'),
            'translate' => __('Text Translation'),
            'enhance' => __('Text Enhancement'),
            'improve_format' => __('Bullet Points Summary'),
            'blog_article' => __('Professional Blog Article'),
            'x_thread' => __('X thread (marketing)'),
            'reading_guide' => __('Reading guide and discussion questions'),
            'audience' => __('Who is this book for?'),
            'glossary' => __('Glossary'),
        ];
    }
    
    /**
     * Save processed text as a file in processed_texts folder
     */
    private function saveProcessedTextFile($processedText, $bookId, $originalFile, $processType, $targetLanguage)
    {
        Log::info('=== SAVE PROCESSED TEXT FILE START ===', [
            'book_id' => $bookId,
            'original_file' => $originalFile,
            'process_type' => $processType,
            'target_language' => $targetLanguage,
            'processed_text_length' => strlen($processedText)
        ]);
        
        try {
            // Get book identify from book ID
            $book = \App\Models\Book::find($bookId);
            $bookIdentify = $book ? $book->book_identify : "book{$bookId}_" . now()->format('YmdHis');
            
            Log::info('Book identify retrieved', [
                'book_id' => $bookId,
                'book_identify' => $bookIdentify
            ]);
            
            // Create processed_texts directory if it doesn't exist
            $processedTextsPath = storage_path('app/private/books/processed_texts');
            if (!file_exists($processedTextsPath)) {
                mkdir($processedTextsPath, 0755, true);
                Log::info('Created processed_texts directory', ['path' => $processedTextsPath]);
            }
            
            // Create book folder using book_identify
            $bookFolderPath = $processedTextsPath . '/' . $bookIdentify;
            if (!file_exists($bookFolderPath)) {
                mkdir($bookFolderPath, 0755, true);
                Log::info('Created book folder', ['path' => $bookFolderPath]);
            }
            
            // Create filename
            $timestamp = now()->format('YmdHis');
            $processedFileName = "processed_{$processType}_{$timestamp}.txt";
            $processedFilePath = $bookFolderPath . '/' . $processedFileName;
            
            Log::info('File details', [
                'processedFileName' => $processedFileName,
                'processedFilePath' => $processedFilePath
            ]);
            
            // Save the processed text to file
            $bytesWritten = file_put_contents($processedFilePath, $processedText);
            
            Log::info('File write result', [
                'bytes_written' => $bytesWritten,
                'file_exists' => file_exists($processedFilePath),
                'file_size' => file_exists($processedFilePath) ? filesize($processedFilePath) : 0
            ]);
            
            if ($bytesWritten === false) {
                Log::error('Failed to write processed text file', [
                    'path' => $processedFilePath,
                    'directory_exists' => is_dir($bookFolderPath),
                    'directory_writable' => is_writable($bookFolderPath)
                ]);
                throw new \Exception('Failed to write processed text file');
            }
            
            // Save file record to database
            $this->saveFileRecordToDatabase($processedFileName, $bookId, $processedText, $processType);
            
            Log::info('=== SAVE PROCESSED TEXT FILE COMPLETED ===', [
                'file_path' => $processedFilePath,
                'file_size' => filesize($processedFilePath),
                'book_identify' => $bookIdentify
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error saving processed text file: ' . $e->getMessage(), [
                'book_id' => $bookId,
                'process_type' => $processType,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Save file record to database
     */
    private function saveFileRecordToDatabase($fileName, $bookId, $processedText, $processType)
    {
        Log::info('Saving file record to database', [
            'file_name' => $fileName,
            'book_id' => $bookId,
            'process_type' => $processType
        ]);
        
        try {
            // Get book identify from book ID
            $book = \App\Models\Book::find($bookId);
            $bookIdentify = $book ? $book->book_identify : "book{$bookId}_" . now()->format('YmdHis');
            
            $fileSize = strlen($processedText);
            $relativePath = $bookIdentify . '/' . $fileName;
            $fileUrl = route('book-files.show', 'processed_texts/' . $relativePath);
            
            \App\Models\FileManager::create([
                'name' => $fileName,
                'path' => 'processed_texts/' . $relativePath,
                'size' => $fileSize,
                'type' => 'txt',
                'url' => $fileUrl,
                'folder' => 'processed_texts',
                'modified_at' => now(),
            ]);
            
            Log::info('File record saved to database successfully', [
                'file_name' => $fileName,
                'path' => 'processed_texts/' . $relativePath,
                'size' => $fileSize,
                'book_identify' => $bookIdentify
            ]);
            
        } catch (\Exception $e) {
            Log::error('Failed to save file record to database', [
                'error' => $e->getMessage(),
                'file_name' => $fileName,
                'book_id' => $bookId
            ]);
            throw $e;
        }
    }
    
    /**
     * Clean text for database storage
     */
    private function cleanText($text)
    {
        if (empty($text)) {
            return '';
        }
        
        // Remove any BOM characters
        $text = str_replace("\xEF\xBB\xBF", '', $text);
        
        // Remove only the most problematic control characters
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        
        // Remove any truncated characters at the end - تحسين لتجنب قطع النص المفيد
        $text = preg_replace('/\?{3,}$/', '', $text); // إزالة علامات استفهام متكررة فقط
        
        // Ensure proper UTF-8 encoding without being too aggressive
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        
        // Trim whitespace
        $text = trim($text);
        
        return $text;
    }
    
    /**
     * Ensure BookInfo record exists for the book
     */
    private function ensureBookInfoExists($bookId, $originalFile, $processedText, $targetLanguage)
    {
        try {
            // تحقق من وجود سجل في books_info
            $bookInfo = \App\Models\BookInfo::where('book_id', $bookId)->first();
            
            if (!$bookInfo) {
                Log::info('No BookInfo found, creating new record', [
                    'book_id' => $bookId,
                    'original_file' => $originalFile
                ]);
                
                // عنوان مؤقت من اسم الملف، إلا أسماء الدمج والملفات المرقّمة فلا تعني شيئًا
                // ("Merged files 0001 untitled"): عنوان فارغ مؤقت يملؤه استخراج المعلومات
                $title = $this->extractTitleFromFileName($originalFile);
                if ($this->isPlaceholder($title)) {
                    $title = 'كتاب بدون عنوان';
                }
                
                // إنشاء سجل في books_info
                $bookInfo = \App\Models\BookInfo::updateOrCreate(
                    [
                        'book_id' => $bookId,
                        'language' => $targetLanguage
                    ],
                    [
                        'title' => $title,
                        'author' => 'غير محدد',
                        'book_summary' => $processedText, // استخدام النص الكامل بدلاً من قطعه
                    ]
                );
                
                Log::info('BookInfo created/updated automatically', [
                    'book_id' => $bookId,
                    'title' => $title,
                    'language' => $targetLanguage,
                    'was_created' => $bookInfo->wasRecentlyCreated
                ]);
            } else {
                Log::info('BookInfo already exists', [
                    'book_id' => $bookId,
                    'book_info_id' => $bookInfo->id
                ]);
            }
            
        } catch (\Exception $e) {
            Log::error('Error ensuring BookInfo exists: ' . $e->getMessage(), [
                'book_id' => $bookId,
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * Extract title from file name
     */
    private function extractTitleFromFileName($fileName)
    {
        // إزالة امتداد الملف
        $nameWithoutExtension = pathinfo($fileName, PATHINFO_FILENAME);
        
        // إزالة الأرقام والتواريخ من نهاية الاسم
        $cleanName = preg_replace('/[-_]\d{8,}$/', '', $nameWithoutExtension);
        
        // تنظيف الاسم من الرموز الخاصة
        $cleanName = preg_replace('/[_-]/', ' ', $cleanName);
        
        // تحويل أول حرف إلى كبير
        $cleanName = ucfirst(trim($cleanName));
        
        return $cleanName ?: 'كتاب بدون عنوان';
    }
    
    /**
     * Extract SEO keywords from article content
     */
    private function extractSeoKeywords(string $content): string
    {
        // Clean content and extract words
        $cleanContent = strip_tags($content);
        $words = str_word_count(strtolower($cleanContent), 1);
        $wordCount = array_count_values($words);
        
        // Remove common words in multiple languages
        $commonWords = [
            // English common words
            'the', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'with', 'by', 'is', 'are', 'was', 'were', 'be', 'been', 'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'could', 'should', 'may', 'might', 'can', 'this', 'that', 'these', 'those', 'a', 'an', 'as', 'so', 'if', 'then', 'else', 'when', 'where', 'why', 'how', 'all', 'any', 'both', 'each', 'few', 'more', 'most', 'other', 'some', 'such', 'no', 'nor', 'not', 'only', 'own', 'same', 'than', 'too', 'very', 'you', 'your', 'yours', 'yourself', 'yourselves', 'i', 'me', 'my', 'myself', 'we', 'our', 'ours', 'ourselves', 'what', 'which', 'who', 'whom', 'whose', 'am', 'is', 'are', 'was', 'were', 'be', 'been', 'being', 'have', 'has', 'had', 'having', 'do', 'does', 'did', 'doing', 'would', 'should', 'could', 'ought', 'im', 'youre', 'hes', 'shes', 'its', 'were', 'theyre', 'ive', 'youve', 'weve', 'theyve', 'id', 'youd', 'hed', 'shed', 'wed', 'theyd', 'ill', 'youll', 'hell', 'shell', 'well', 'theyll', 'isnt', 'arent', 'wasnt', 'werent', 'hasnt', 'havent', 'hadnt', 'doesnt', 'dont', 'didnt', 'wont', 'wouldnt', 'couldnt', 'shouldnt', 'let', 'lets', 'thats', 'whos', 'whats', 'heres', 'theres', 'whens', 'wheres', 'whys', 'hows',
            
            // Arabic common words
            'في', 'من', 'إلى', 'على', 'هذا', 'هذه', 'ذلك', 'تلك', 'التي', 'الذي', 'الذين', 'اللاتي', 'اللائي', 'هو', 'هي', 'هم', 'هن', 'أنا', 'نحن', 'أنت', 'أنتما', 'أنتم', 'أنتن', 'هو', 'هي', 'هما', 'هم', 'هن', 'كان', 'كانت', 'كانوا', 'كن', 'يكون', 'تكون', 'يكونون', 'تكونون', 'أكون', 'نكون', 'يكون', 'تكون', 'يكونون', 'تكونون', 'أكون', 'نكون', 'له', 'لها', 'لهما', 'لهم', 'لهن', 'لي', 'لنا', 'لك', 'لكما', 'لكم', 'لكن', 'له', 'لها', 'لهما', 'لهم', 'لهن', 'لي', 'لنا', 'لك', 'لكما', 'لكم', 'لكن',
            
            // French common words
            'le', 'la', 'les', 'un', 'une', 'des', 'du', 'de', 'et', 'ou', 'mais', 'dans', 'sur', 'avec', 'sans', 'pour', 'par', 'contre', 'chez', 'chez', 'sous', 'entre', 'devant', 'derrière', 'avant', 'après', 'pendant', 'depuis', 'jusqu', 'vers', 'vers', 'selon', 'selon', 'd', 'après', 'avant', 'pendant', 'depuis', 'jusqu', 'vers', 'selon', 'd', 'après', 'avant', 'pendant', 'depuis', 'jusqu', 'vers', 'selon',
            
            // Spanish common words
            'el', 'la', 'los', 'las', 'un', 'una', 'unos', 'unas', 'y', 'o', 'pero', 'en', 'sobre', 'con', 'sin', 'para', 'por', 'contra', 'entre', 'después', 'antes', 'durante', 'desde', 'hasta', 'hacia', 'según', 'según', 'de', 'del', 'al', 'a', 'ante', 'bajo', 'cabe', 'con', 'contra', 'de', 'desde', 'durante', 'en', 'entre', 'hacia', 'hasta', 'mediante', 'para', 'por', 'según', 'sin', 'so', 'sobre', 'tras',
            
            // German common words
            'der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'eines', 'einer', 'einem', 'einen', 'und', 'oder', 'aber', 'in', 'auf', 'mit', 'ohne', 'für', 'gegen', 'zwischen', 'vor', 'nach', 'während', 'seit', 'bis', 'zu', 'nach', 'von', 'aus', 'bei', 'seit', 'trotz', 'wegen', 'dank', 'an', 'auf', 'hinter', 'in', 'neben', 'über', 'unter', 'vor', 'zwischen',
            
            // Single letters and numbers
            'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'n', 'o', 'p', 'q', 'r', 's', 't', 'u', 'v', 'w', 'x', 'y', 'z', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'
        ];
        
        // Remove common words
        foreach ($commonWords as $word) {
            unset($wordCount[$word]);
        }
        
        // Filter out words that are too short (less than 3 characters)
        $filteredWords = [];
        foreach ($wordCount as $word => $count) {
            if (strlen($word) >= 3 && $count >= 2) { // Only words that appear at least twice
                $filteredWords[$word] = $count;
            }
        }
        
        // Sort by frequency and get top 15 keywords
        arsort($filteredWords);
        $keywords = array_slice(array_keys($filteredWords), 0, 15);
        
        // If we don't have enough keywords, add some from the original list
        if (count($keywords) < 5) {
            $additionalKeywords = array_slice(array_keys($wordCount), 0, 10);
            $keywords = array_merge($keywords, $additionalKeywords);
            $keywords = array_unique($keywords);
        }
        
        return implode(', ', $keywords);
    }

    /**
     * Get available languages
     */
    public function getAvailableLanguages()
    {
        $languages = [
            'English', 'Arabic', 'French', 'Spanish', 'German', 'Italian',
            'Portuguese', 'Russian', 'Chinese', 'Japanese', 'Korean', 'Turkish',
            'Persian', 'Urdu', 'Hindi', 'Bengali', 'Indonesian'
        ];
        
        $result = [];
        foreach ($languages as $language) {
            $result[$language] = LanguageHelper::arabizeLanguageName($language);
        }
        
        return $result;
    }
}