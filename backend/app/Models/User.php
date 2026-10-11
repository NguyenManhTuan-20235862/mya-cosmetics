<?php
namespace App\Models;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
class User extends Authenticatable implements FilamentUser {
    use HasApiTokens, Notifiable;
    protected $fillable = ['name', 'email', 'password', 'phone', 'avatar_path', 'gender', 'birthday', 'skin_type', 'skin_concerns'];
    protected $hidden = ['password', 'remember_token'];
    protected function casts(): array { return ['is_active' => 'boolean', 'password' => 'hashed', 'email_verified_at' => 'datetime', 'last_login_at' => 'datetime', 'birthday' => 'date', 'skin_concerns' => \App\Casts\PostgresTextArray::class, 'loyalty_points' => 'integer']; }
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
