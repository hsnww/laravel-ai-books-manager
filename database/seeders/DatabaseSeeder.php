<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // إنشاء الأدوار والصلاحيات أولاً
        $this->call([
            RolesAndPermissionsSeeder::class,
            AiPromptsSeeder::class,
        ]);
        
        // إنشاء المستخدمين التجريبيين
        User::factory(10)->create();
        
        // إنشاء مستخدم مدير رئيسي
        $superAdmin = User::factory()->create([
            'name' => 'Super Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('123456789'),
        ]);
        $superAdmin->assignRole('super_admin');
        
        // إعطاء أدوار عشوائية للمستخدمين الآخرين
        $users = User::where('email', '!=', 'admin@example.com')->get();
        $roles = ['admin', 'moderator', 'user'];
        
        foreach ($users as $user) {
            $user->assignRole($roles[array_rand($roles)]);
        }
    }
}
