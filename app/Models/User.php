<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Locales the application and its emails support.
     *
     * @var list<string>
     */
    public const SUPPORTED_LOCALES = ['vi', 'en'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'first_name',
        'last_name',
        'phone_number',
        'phone_country',
        'email',
        'locale',
        'is_active',
        'default_address_id',
        'password',
        'provider',
        'provider_id',
        'avatar',
        'gender',
        'date_of_birth',
        'shop_status',
        'approved_at',
        'suspended_until',
        'shop_settings',
        'rejection_reason',
        'suspension_reason',
        'shop_logo',
        'shop_description',
        'bank_name',
        'bank_bin',
        'bank_account_number',
        'bank_account_name',
        'notification_preferences',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
            'is_active' => 'boolean',
            'date_of_birth' => 'date',
            'approved_at' => 'datetime',
            'suspended_until' => 'datetime',
            'shop_settings' => 'array',
            'notification_preferences' => 'array',
        ];
    }

    public function role(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'seller_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(UserAddress::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_id', 'id');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'user_id');
    }

    public function receivedConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'receiver_id');
    }

    public function isAdmin(): bool
    {
        return $this->roles()->where('name->en', 'Admin')->exists();
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function scopeSellers(Builder $query): Builder
    {
        return $query->whereHas('roles', fn (Builder $roleQuery) => $roleQuery->where('name->en', 'Seller'));
    }

    public function scopeActiveShops(Builder $query): Builder
    {
        return $query->sellers()->where('shop_status', 'active');
    }

    public function scopeShopStatus(Builder $query, string $status): Builder
    {
        return $query->where('shop_status', $status);
    }

    /**
     * Get the shipper profile associated with the user.
     */
    public function shipperProfile(): HasOne
    {
        return $this->hasOne(ShipperProfile::class);
    }

    /**
     * Check if user has the Shipper role.
     */
    public function isShipper(): bool
    {
        return $this->roles()->where('name->en', 'Shipper')->exists();
    }

    /**
     * Generate a unique username.
     * Note: Username can be updated later in ProfileController with uniqueness validation.
     */
    public static function generateUniqueUsername(): string
    {
        do {
            $username = 'user_'.Str::random(8);
            $exists = static::where('username', $username)->exists();
        } while ($exists);

        return $username;
    }

    /**
     * Get the user's full name.
     */
    public function getFullNameAttribute(): string
    {
        return trim($this->last_name.' '.$this->first_name) ?: $this->username;
    }

    /**
     * Get the user's avatar URL or generate a placeholder.
     */
    public function getAvatarUrlAttribute(): string
    {
        if ($this->avatar) {
            // If it's a Google avatar URL, return as is
            if (str_starts_with($this->avatar, 'http')) {
                return $this->avatar;
            }

            // If it's a local file path, return storage URL
            return asset('storage/'.$this->avatar);
        }

        // Generate avatar from first letter of name or username
        $name = $this->first_name ?: $this->username;
        $initial = strtoupper(substr($name, 0, 1));

        // Generate placeholder avatar URL using UI Avatars service
        return 'https://ui-avatars.com/api/?name='.urlencode($initial).
               '&color=fff&background=1976D2&size=100&rounded=true';
    }

    /**
     * Check if user is registered via Google.
     */
    public function isGoogleUser(): bool
    {
        return $this->provider === 'google';
    }

    /**
     * Get user's wishlist items.
     */
    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    /**
     * Get user's reviews.
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Check if user is a seller.
     */
    public function isSeller(): bool
    {
        return $this->roles()->where('name->en', 'Seller')->exists();
    }

    /**
     * Check if user is a customer.
     */
    public function isCustomer(): bool
    {
        return $this->roles()->where('name->en', 'Customer')->exists();
    }

    /**
     * Get user's default address.
     */
    public function defaultAddress(): BelongsTo
    {
        return $this->belongsTo(UserAddress::class, 'default_address_id');
    }

    /**
     * Get shipper ratings given by customers
     */
    public function shipperRatings(): HasMany
    {
        return $this->hasMany(ShipperRating::class, 'shipper_id');
    }

    /**
     * Get ratings given by this user to shippers
     */
    public function givenShipperRatings(): HasMany
    {
        return $this->hasMany(ShipperRating::class, 'customer_id');
    }

    public function shopAuditLogs(): HasMany
    {
        return $this->hasMany(ShopAuditLog::class, 'shop_id');
    }

    public function managedShopAuditLogs(): HasMany
    {
        return $this->hasMany(ShopAuditLog::class, 'admin_id');
    }

    public function shopViolations(): HasMany
    {
        return $this->hasMany(ShopViolation::class, 'shop_id');
    }

    public function reportedShopViolations(): HasMany
    {
        return $this->hasMany(ShopViolation::class, 'reported_by');
    }

    /**
     * Get international addresses for this user
     */
    public function internationalAddresses()
    {
        return $this->morphMany(InternationalAddress::class, 'addressable');
    }

    /**
     * Get default wishlist
     */
    public function defaultWishlist()
    {
        return $this->wishlists()->where('is_default', true)->first();
    }

    /**
     * Get product questions asked by this user
     */
    public function productQuestions(): HasMany
    {
        return $this->hasMany(ProductQuestion::class);
    }

    /**
     * Get product answers provided by this user
     */
    public function productAnswers(): HasMany
    {
        return $this->hasMany(ProductAnswer::class);
    }

    /**
     * Get orders assigned to this shipper
     */
    public function assignedOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'shipper_id');
    }

    /**
     * Get shipment journeys handled by this shipper
     */
    public function shipmentJourneys(): HasMany
    {
        return $this->hasMany(ShipmentJourney::class, 'shipper_id');
    }

    /**
     * Get shops owned by this user
     */
    public function ownedShops(): HasMany
    {
        return $this->hasMany(Shop::class, 'owner_id');
    }

    /**
     * Seller promotions created by this user
     */
    public function sellerPromotions(): HasMany
    {
        return $this->hasMany(Promotion::class, 'seller_id', 'id');
    }

    /**
     * Unified ShopNest wallet for this user (customer, seller or admin).
     */
    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class, 'user_id', 'id');
    }

    /**
     * @deprecated Use wallet() instead. Kept for older promotion code paths.
     */
    public function promotionWallet(): HasOne
    {
        return $this->hasOne(Wallet::class, 'user_id', 'id');
    }

    /**
     * Platform promotion participations
     */
    public function promotionParticipations(): HasMany
    {
        return $this->hasMany(SellerPromotionParticipation::class, 'seller_id', 'id');
    }

    /**
     * Get user's notifications
     */
    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'user_id', 'id');
    }

    /**
     * Whether the user accepts the given notification category.
     *
     * Seller settings expose one switch per category and one switch turns off
     * both the in-app row and the queued mail for that category.
     */
    public function wantsNotification(string $key): bool
    {
        $preferences = $this->notification_preferences ?? [];

        return (bool) ($preferences[$key] ?? true);
    }

    /**
     * Get user's primary role name (lowercase)
     */
    public function getRoleNameAttribute(): ?string
    {
        $role = $this->role()->first();
        if (! $role) {
            return null;
        }

        $roleName = $role->getTranslation('name', 'en');

        return $roleName ? strtolower($roleName) : null;
    }

    /**
     * Get average shipper rating
     */
    public function getAverageShipperRatingAttribute()
    {
        return $this->shipperRatings()->avg('rating');
    }

    public function getShopStatusBadgeAttribute(): string
    {
        return match ($this->shop_status) {
            'pending' => 'warning',
            'active' => 'success',
            'suspended' => 'danger',
            'rejected' => 'secondary',
            default => 'secondary',
        };
    }

    /**
     * Set the phone number attribute, normalizing it.
     */
    public function setPhoneNumberAttribute($value)
    {
        if ($value) {
            // Remove all spaces
            $value = str_replace(' ', '', $value);
            // If starts with 0, replace with +84 (assuming Vietnam)
            if (str_starts_with($value, '0')) {
                $value = '+84'.substr($value, 1);
            }
            // Ensure it starts with +
            if (! str_starts_with($value, '+')) {
                $value = '+'.$value;
            }
        }
        $this->attributes['phone_number'] = $value;
    }

    /**
     * Determine if the user has verified their email address.
     * Users without email are considered "verified" (registered via phone/username).
     * Only users with email need verification.
     */
    public function hasVerifiedEmail(): bool
    {
        // If no email, consider verified (phone/username registration)
        if (! $this->email) {
            return true;
        }

        // If has email, check if it's verified
        return ! is_null($this->email_verified_at);
    }

    /**
     * Mark the given user's email as verified.
     * Only mark if user has an email address.
     */
    public function markEmailAsVerified(): bool
    {
        if ($this->email) {
            return $this->forceFill([
                'email_verified_at' => $this->freshTimestamp(),
            ])->save();
        }

        return true; // Consider verified if no email
    }

    /**
     * Send the email verification notification.
     * Only send if user has an email address.
     *
     * Notification được queue để SMTP không chặn/làm hỏng request đăng ký.
     */
    public function sendEmailVerificationNotification(): void
    {
        if ($this->email) {
            $this->notify(new VerifyEmailNotification);
        }
    }

    /**
     * Send the password reset notification (queued).
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Locale used for outgoing email/notifications.
     *
     * Users can switch language at /language; the choice is stored on the
     * account so mails sent from another device (or from a queue worker
     * without a session) still use the same language.
     */
    public function preferredLocale(): string
    {
        $locale = $this->getAttribute('locale');

        return in_array($locale, self::SUPPORTED_LOCALES, true) ? $locale : config('app.locale', 'vi');
    }

    /**
     * Name used in email greetings, falling back to the username.
     */
    public function mailName(): string
    {
        $name = trim((string) ($this->first_name ?? '').' '.(string) ($this->last_name ?? ''));

        return $name !== '' ? $name : (string) ($this->username ?? '');
    }
}
