<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * القائمة البريدية في Brevo (واجهة API v3):
 *  - مجلد واحد للموقع، وقائمة لكل لغة ("Nibras Books – Arabic")، تُنشأ عند أول مشترك بتلك اللغة،
 *    ويُحفظ رقمها في إعدادات الموقع (brevo_list_Arabic).
 *  - المشترك يُضاف بعد تأكيده بريده من موقعنا (تأكيد مزدوج)، والحملات وإلغاء الاشتراك من Brevo نفسه.
 */
class BrevoService
{
    private const BASE = 'https://api.brevo.com/v3';

    public function configured(): bool
    {
        return filled(config('services.brevo.api_key'));
    }

    /** يضيف المشترك (أو يحدّثه) في قائمة لغته */
    public function subscribe(string $email, string $language): void
    {
        $listId = $this->listFor($language);

        $response = $this->http()->post(self::BASE . '/contacts', [
            'email' => $email,
            'listIds' => [$listId],
            'updateEnabled' => true,
        ]);

        // 201 أُنشئ، 204 حُدِّث
        if (! $response->successful()) {
            throw new RuntimeException('Brevo contact: ' . $response->status() . ' ' . mb_substr($response->body(), 0, 300));
        }
    }

    /** رقم قائمة اللغة في Brevo (يُنشئها مع المجلد عند الحاجة) */
    public function listFor(string $language): int
    {
        $key = "brevo_list_{$language}";
        if ($id = SiteSetting::value($key)) {
            return (int) $id;
        }

        $name = config('services.brevo.folder') . ' – ' . $language;

        // قائمة بالاسم نفسه موجودة (أُنشئت يدويًا أو ضاع رقمها)؟
        foreach ($this->all('/contacts/lists', 'lists') as $list) {
            if (($list['name'] ?? '') === $name) {
                SiteSetting::saveMany([$key => (string) $list['id']]);

                return (int) $list['id'];
            }
        }

        $response = $this->http()->post(self::BASE . '/contacts/lists', ['name' => $name, 'folderId' => $this->folderId()]);
        if (! $response->successful() || ! $response->json('id')) {
            throw new RuntimeException('Brevo list: ' . $response->status() . ' ' . mb_substr($response->body(), 0, 300));
        }

        SiteSetting::saveMany([$key => (string) $response->json('id')]);

        return (int) $response->json('id');
    }

    private function folderId(): int
    {
        if ($id = SiteSetting::value('brevo_folder_id')) {
            return (int) $id;
        }

        $name = config('services.brevo.folder');
        $id = collect($this->all('/contacts/folders', 'folders'))->firstWhere('name', $name)['id'] ?? null;

        if (! $id) {
            $response = $this->http()->post(self::BASE . '/contacts/folders', ['name' => $name]);
            if (! $response->successful() || ! $response->json('id')) {
                throw new RuntimeException('Brevo folder: ' . $response->status() . ' ' . mb_substr($response->body(), 0, 300));
            }
            $id = $response->json('id');
        }

        SiteSetting::saveMany(['brevo_folder_id' => (string) $id]);

        return (int) $id;
    }

    /** كل عناصر قائمة Brevo بصفحات من 50 */
    private function all(string $path, string $key): array
    {
        $items = [];
        for ($offset = 0; $offset < 1000; $offset += 50) {
            $response = $this->http()->get(self::BASE . $path, ['limit' => 50, 'offset' => $offset]);
            if (! $response->successful()) {
                throw new RuntimeException("Brevo {$path}: " . $response->status() . ' ' . mb_substr($response->body(), 0, 300));
            }
            $page = $response->json($key) ?? [];
            $items = array_merge($items, $page);
            if (count($page) < 50) {
                break;
            }
        }

        return $items;
    }

    private function http(): PendingRequest
    {
        if (! $this->configured()) {
            throw new RuntimeException('BREVO_API_KEY is not set.');
        }

        return Http::withHeaders(['api-key' => config('services.brevo.api_key')])
            ->acceptJson()->asJson()->timeout(20)->retry(2, 1000, throw: false);
    }
}
