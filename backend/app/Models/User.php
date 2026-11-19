<?php
namespace App\Models;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
class User extends Authenticatable implements FilamentUser, \Illuminate\Contracts\Auth\MustVerifyEmail, \Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication, \Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery {
    use HasApiTokens, Notifiable;
    protected $fillable = ['name', 'email', 'password', 'phone', 'avatar_path', 'gender', 'birthday', 'skin_type', 'skin_concerns'];
    protected $hidden = ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'];
    protected function casts(): array { return ['app_authentication_secret'=>'encrypted','app_authentication_recovery_codes'=>'encrypted:array','is_active' => 'boolean', 'password' => 'hashed', 'email_verified_at' => 'datetime', 'last_login_at' => 'datetime', 'birthday' => 'date', 'skin_concerns' => \App\Casts\PostgresTextArray::class, 'loyalty_points' => 'integer']; }
    public function getAppAuthenticationSecret(): ?string {return $this->app_authentication_secret;}
    public function saveAppAuthenticationSecret(#[\SensitiveParameter] ?string $secret): void {
        $this->forceFill(['app_authentication_secret'=>$secret])->save();
        app(\App\Services\AuditService::class)->record($this,$secret===null ? 'account.mfa_disabled' : 'account.mfa_enabled',$this);
    }
    public function getAppAuthenticationHolderName(): string {return $this->email;}
    public function getAppAuthenticationRecoveryCodes(): ?array {return $this->app_authentication_recovery_codes;}
    public function saveAppAuthenticationRecoveryCodes(#[\SensitiveParameter] ?array $codes): void {$this->forceFill(['app_authentication_recovery_codes'=>$codes])->save();}
    // Only storefront customers get the storefront verification link; backoffice accounts are protected by MFA instead.
    public function sendEmailVerificationNotification(): void { if ($this->role === 'customer' && ! $this->hasVerifiedEmail()) { $this->notify(new \App\Notifications\VerifyCustomerEmail); } }
    public function sendPasswordResetNotification($token): void {
        $this->notify(new \App\Notifications\CustomerPasswordReset($token));
    }
    public function isAdmin(): bool { return $this->role === 'admin' && $this->is_active; }
    public function isStaff(): bool { return $this->role === 'staff' && $this->is_active; }
    public function isBackoffice(): bool { return $this->isAdmin() || $this->isStaff(); }
    public function canAccessPanel(Panel $panel): bool { return $panel->getId() === 'admin' && $this->isBackoffice(); }
    public function contactMessages(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(ContactMessage::class); }
    public function assignedMessages(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(ContactMessage::class, 'assigned_to'); }
    public function posts(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Post::class, 'author_id'); }
    public function inventoryMovements(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(InventoryMovement::class, 'created_by'); }
    public function auditLogs(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(AuditLog::class); }
    public function addresses(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Address::class); }
    public function oauthAccounts(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(UserOauthAccount::class); }
    public function cart(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(Cart::class); }
    public function orders(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Order::class); }
    public function reviews(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Review::class); }
    public function loyaltyTransactions(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(LoyaltyTransaction::class); }
    public function wishlistProducts(): \Illuminate\Database\Eloquent\Relations\BelongsToMany {
        return $this->belongsToMany(Product::class, 'wishlists')->using(Wishlist::class)->withPivot('created_at');
    }
}
