<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** إدارة الأعضاء: الحذف المتعدد (دون المدير نفسه والمدير العام)، وإشعار تسجيل العضو الجديد */
class UserAdminTest extends TestCase
{
    use DatabaseTruncation;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('moderator', 'web');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super_admin');
    }

    public function test_bulk_delete_skips_yourself_and_super_admins(): void
    {
        $other = User::factory()->create();
        $other->assignRole('super_admin');
        $fakes = User::factory(3)->create()->each->assignRole('moderator');

        Livewire::actingAs($this->admin)->test(ListUsers::class)
            ->callTableBulkAction('delete', [$this->admin, $other, ...$fakes]);

        $this->assertSame(0, User::whereIn('id', $fakes->pluck('id'))->count());
        $this->assertNotNull($this->admin->fresh());
        $this->assertNotNull($other->fresh());
    }

    public function test_a_new_member_notifies_the_super_admins_once(): void
    {
        $member = User::factory()->create(['name' => 'عضو جديد']);
        event(new Registered($member));

        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertStringContainsString('عضو جديد', json_encode($this->admin->notifications()->first()->data, JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, $member->notifications()->count());
    }
}
