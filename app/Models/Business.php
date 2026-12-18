<?php

namespace App\Models;

use App\Support\CurrencyDisplay;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\SoftDeletes;

class Business extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'name',
        'email',
        'phone',
        'address',
        'logo',
        'percentage_charge',
        'minimum_amount',
        'type',
        'package',
        'package_services',
        'account_number',
        'account_balance',
        'available_balance',
        'held_balance',
        'total_balance',
        'card_available_balance',
        'card_held_balance',
        'card_total_balance',
        'withdrawal_pin',
        'use_custom_withdrawal_tiers',
        'accepting_stationery_orders',
        'stationery_verified_at',
        'registration_verified_at',
        'rating',
        'total_ratings',
        'views_count',
        'mode',
        'date',
        'country',
        'city',
        'timezone',
        'business_category_id',
        'country_id',
        'currency_code',
        'exchange_rate',
        'enabled_feature_ids',
        'shop_number',
        'social_media_handles',
        'website_link',
    ];

    //cast
    protected $casts = [
        'enabled_feature_ids' => 'array',
        'package_services' => 'array',
        'social_media_handles' => 'array',
        'exchange_rate' => 'float',
        'available_balance' => 'decimal:2',
        'held_balance' => 'decimal:2',
        'total_balance' => 'decimal:2',
        'card_available_balance' => 'decimal:2',
        'card_held_balance' => 'decimal:2',
        'card_total_balance' => 'decimal:2',
        'use_custom_withdrawal_tiers' => 'boolean',
        'accepting_stationery_orders' => 'boolean',
        'stationery_verified_at' => 'datetime',
        'registration_verified_at' => 'datetime',
        'rating' => 'decimal:2',
        'total_ratings' => 'integer',
    ];

    protected $hidden = [
        'withdrawal_pin',
    ];

    /**
     * Mutator to ensure enabled_feature_ids is always an array of integers
     */
    public function setEnabledFeatureIdsAttribute($value)
    {
        if (is_null($value)) {
            $this->attributes['enabled_feature_ids'] = json_encode([]);
        } else {
            // Ensure all values are integers
            $ids = is_array($value) ? $value : json_decode($value, true) ?? [];
            $ids = array_map('intval', array_filter($ids));
            $this->attributes['enabled_feature_ids'] = json_encode(array_values($ids));
        }
    }

    // a businness has many users
    public function users()
    {
        return $this->hasMany(User::class);
    }

    //a business has many transactions
    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    //a business has many business categories
    public function businessCategory()
    {
        return $this->belongsTo(BusinessCategory::class);
    }

    public function registrationDocuments()
    {
        return $this->hasMany(BusinessRegistrationDocument::class);
    }

    public function countryRef()
    {
        return $this->belongsTo(Country::class, 'country_id');
    }

    public function balanceLedgers()
    {
        return $this->hasMany(BusinessBalanceLedger::class);
    }

    public function withdrawalRequests()
    {
        return $this->hasMany(WithdrawalRequest::class);
    }

    public function reviews()
    {
        return $this->hasMany(BusinessReview::class);
    }

    public function withdrawalFeeTiers()
    {
        return $this->hasMany(WithdrawalFeeTier::class);
    }

    public function canteens()
    {
        return $this->hasMany(Canteen::class);
    }

    public function pocketPayCards()
    {
        return $this->hasMany(PocketPayCard::class);
    }

    public function hasWithdrawalPin(): bool
    {
        return ! empty($this->withdrawal_pin);
    }

    public function displayCurrency(): string
    {
        return CurrencyDisplay::code($this->currency_code);
    }

    public function feeScheduleCode(): string
    {
        return CurrencyDisplay::feeScheduleCode($this->currency_code);
    }

    public function mobileMoneyNetworkLabel(): string
    {
        return $this->feeScheduleCode() === 'KSH' ? 'M-Pesa/Airtel' : 'MTN/Airtel';
    }

    public function isStationeryVerified(): bool
    {
        return $this->stationery_verified_at !== null;
    }

    public function isRegistrationVerified(): bool
    {
        return $this->registration_verified_at !== null;
    }

    

    /**
     * Default enabled features from the business category (when none selected explicitly).
     */
    public static function defaultEnabledFeatureIdsFromCategory(?int $categoryId): array
    {
        if (! $categoryId) {
            return [];
        }

        $category = BusinessCategory::find($categoryId);

        if (! $category || empty($category->feature_ids)) {
            return [];
        }

        return array_values(array_map('intval', $category->feature_ids));
    }

    protected static function booted()
    {
        static::creating(function ($business) {
            $business->uuid = (string) Str::uuid();
        });

        static::saving(function (Business $business) {
            if (empty($business->enabled_feature_ids) && $business->business_category_id) {
                $business->enabled_feature_ids = static::defaultEnabledFeatureIdsFromCategory(
                    (int) $business->business_category_id
                );
            }
        });
    }

    public function getRouteKeyName()
    {
        return 'uuid';
    }

    /**
     * Check if a business has a specific feature enabled
     */
    public function hasFeature($featureId)
    {
        if (!$this->enabled_feature_ids) {
            return false;
        }
        
        // Ensure both are compared as integers to avoid type mismatch
        $enabledIds = array_map('intval', $this->enabled_feature_ids);
        $featureId = (int) $featureId;
        
        return in_array($featureId, $enabledIds, true);
    }

    /**
     * Check if a business has a feature by name
     * Returns true if:
     * 1. The feature exists (not soft-deleted)
     * 2. The feature is enabled for this business (in enabled_feature_ids)
     * 
     * Note: If a feature is enabled for the business, it will show even if not in the category.
     * The category's feature_ids is used for filtering available features in the edit form,
     * but doesn't restrict what can be displayed in the sidebar.
     */
    public function hasFeatureByName($featureName)
    {
        // Only get non-soft-deleted features
        $feature = \App\Models\Feature::where('name', $featureName)->first();
        
        if (!$feature) {
            return false;
        }
        
        // Check if feature is enabled for this business
        // If it's enabled, show it regardless of category restrictions
        return $this->hasFeature($feature->id);
    }

    public function enabledFeatureNames(): array
    {
        $ids = array_map('intval', $this->enabled_feature_ids ?? []);
        if ($ids === []) {
            return [];
        }

        return Feature::query()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->pluck('name')
            ->values()
            ->all();
    }

    public function enabledFeatureGroups(): array
    {
        $ids = array_map('intval', $this->enabled_feature_ids ?? []);
        if ($ids === []) {
            return [];
        }

        return Feature::query()
            ->whereIn('id', $ids)
            ->pluck('group')
            ->unique()
            ->filter()
            ->values()
            ->all();
    }

    public function hasFeaturesInGroup(string $group): bool
    {
        return in_array($group, $this->enabledFeatureGroups(), true);
    }

    public function isSchool(): bool
    {
        if ($this->hasFeaturesInGroup(Feature::GROUP_SCHOOL)) {
            return true;
        }

        $type = strtolower((string) $this->type);
        if (str_contains($type, 'school')) {
            return true;
        }

        $category = strtolower((string) ($this->relationLoaded('businessCategory')
            ? ($this->businessCategory?->name ?? '')
            : ($this->businessCategory()->value('name') ?? '')));

        return str_contains($category, 'school');
    }

    public function isChurch(): bool
    {
        if ($this->hasFeaturesInGroup(Feature::GROUP_CHURCH) || $this->hasFeatureByName('Kids Church')) {
            return true;
        }

        $type = strtolower((string) $this->type);
        if (str_contains($type, 'church') || str_contains($type, 'ministry')) {
            return true;
        }

        $category = strtolower((string) ($this->relationLoaded('businessCategory')
            ? ($this->businessCategory?->name ?? '')
            : ($this->businessCategory()->value('name') ?? '')));

        return str_contains($category, 'church') || str_contains($category, 'ministry');
    }

    public function isClinic(): bool
    {
        $type = strtolower((string) $this->type);
        $name = strtolower((string) $this->name);
        $category = strtolower($this->categoryName());

        if (str_contains($type, 'clinic') || str_contains($name, 'clinic') || str_contains($category, 'clinic')) {
            return true;
        }

        return $this->hasFeatureByName('Kids Clinics') && ! $this->isSchool();
    }

    protected function categoryName(): string
    {
        if ($this->relationLoaded('businessCategory')) {
            return (string) ($this->businessCategory?->name ?? '');
        }

        return (string) ($this->businessCategory()->value('name') ?? '');
    }

    public function packagePayload(?ParentGuardian $parent = null): array
    {
        return \App\Support\OrganisationPackage::payload($this, $parent);
    }

    public function timezoneName(): string
    {
        $timezone = is_string($this->timezone) ? $this->timezone : '';
        if ($timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
            return $timezone;
        }

        return (string) config('app.timezone', 'Africa/Nairobi');
    }

    public function usesKidsChurchHub(): bool
    {
        return $this->isChurch() && ! $this->isSchool();
    }

    public function kidsChurchHubUrl(string $tab = 'children'): string
    {
        return route('kids-church.index', ['tab' => $tab]);
    }

    public function kidsChurchOrRoute(string $routeName, string $tab): string
    {
        return $this->usesKidsChurchHub()
            ? $this->kidsChurchHubUrl($tab)
            : route($routeName);
    }
}
