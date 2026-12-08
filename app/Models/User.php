<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail, FilamentUser
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'email_verified',
        'email_verification_token',
        'profile_image',
        'bio',
        'reset_token',
        'reset_token_expires',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'email_verification_token',
        'reset_token',
        'reset_token_expires',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'email_verified' => 'boolean',
            'is_active' => 'boolean',
            'reset_token_expires' => 'datetime',
        ];
    }

    /**
     * Determine if the user can access the Filament admin panel.
     */
    /** لوحة الإدارة لمن يدير الكتب فقط (فيها رفع الكتب)، والأقسام الحساسة داخلها مقيدة أكثر */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->canManageBooks();
    }

    /**
     * رفع الكتب وكل أدواتها (الملفات، معالجة PDF، تقسيم النص، المعالجة الذكية، الأغلفة):
     * super_admin و admin، أو من مُنح صلاحية books.manage صراحةً. غير ذلك ممنوع.
     */
    public function canManageBooks(): bool
    {
        return $this->hasRole(['super_admin', 'admin']) || $this->hasPermissionTo('books.manage');
    }

    /**
     * مدير الموقع: وحده يدخل لوحة الإدارة (Filament) ويرى رابط "إدارة الموقع".
     * شرط واحد للدخول ولإظهار الرابط، حتى لا يرى العضو رابطًا يعيد له 403.
     */
    public function isSiteAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    /** حركات محفظة النقاط (المحادثة مع الكتاب) */
    public function pointTransactions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PointTransaction::class)->latest('id');
    }

    public function bookChats(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BookChat::class);
    }

    /** رسائل محادثاته مع الكتب كلها (لقياس استهلاكه) */
    public function chatMessages(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(BookChatMessage::class, BookChat::class);
    }
}
