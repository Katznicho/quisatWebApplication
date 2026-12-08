<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;
use Lab404\Impersonate\Models\Impersonate;
use Illuminate\Support\Str;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens;
    use HasFactory;
    use HasProfilePhoto;
    use Notifiable;
    use TwoFactorAuthenticatable;
    use Impersonate;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'uuid',
        'name',
        'email',
        'phone',
        'password',
        'status',
        'business_id',
        'branch_id',
        'role_id',
        'class_room_id',
        'profile_photo_path',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'profile_photo_url',
    ];

    /**
     * Existing school staff keep access. New accounts must click the email link.
     */
    public function mustVerifyEmailBeforeAccess(): bool
    {
        if ($this->hasVerifiedEmail()) {
            return false;
        }

        $cutoff = config('signup.verify_required_after');

        if (! is_string($cutoff) || $cutoff === '') {
            return true;
        }

        return $this->created_at !== null && $this->created_at->gte($cutoff);
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function classRoom()
    {
        return $this->belongsTo(ClassRoom::class, 'class_room_id');
    }

    public function timetables()
    {
        return $this->hasMany(Timetable::class, 'teacher_id');
    }

    // Helper methods for user types
    public function isAdmin()
    {
        return $this->business_id == 1;
    }

    public function isStaff()
    {
        return $this->business_id != 1 && $this->role && $this->role->name === 'Staff';
    }

    public function isBusinessAdmin()
    {
        return $this->business_id != 1 && $this->role && $this->role->name === 'Admin';
    }

    public function mustUseTwoFactor(): bool
    {
        return $this->isAdmin() || $this->isBusinessAdmin();
    }

    public function canImpersonate()
    {
        return $this->isAdmin();
    }

    public function canBeImpersonated()
    {
        return ! $this->isAdmin();
    }

    public function permissionNames(): array
    {
        $permissions = $this->role?->permissions ?? [];
        if (is_string($permissions)) {
            $decoded = json_decode($permissions, true);
            $permissions = is_array($decoded) ? $decoded : [];
        }

        return is_array($permissions) ? array_values($permissions) : [];
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissionNames(), true);
    }

    public function canViewStaffAttendance(): bool
    {
        return $this->isAdmin() || $this->isBusinessAdmin() || $this->hasPermission('View staff attendance');
    }

    public function canCorrectStaffAttendance(): bool
    {
        return $this->isAdmin() || $this->isBusinessAdmin() || $this->hasPermission('Correct staff attendance');
    }

    public function canRecordStaffAttendanceForOthers(): bool
    {
        return $this->isAdmin() || $this->isBusinessAdmin() || $this->hasPermission('Record staff attendance for others');
    }

    public function canManageSmallGroups(): bool
    {
        return $this->isAdmin() || $this->isBusinessAdmin() || $this->hasPermission('Manage small groups');
    }

    public function canViewSmallGroups(): bool
    {
        return $this->canManageSmallGroups()
            || $this->hasPermission('View small groups')
            || $this->hasPermission('Verify small group attendance');
    }

    public function canVerifySmallGroupAttendance(): bool
    {
        return $this->isAdmin() || $this->isBusinessAdmin() || $this->hasPermission('Verify small group attendance') || $this->canManageSmallGroups();
    }

    protected static function booted()
    {
        static::creating(function ($user) {
            $user->uuid = (string) Str::uuid();
        });
    }

    public function getRouteKeyName()
    {
        return 'uuid';
    }

    // Chat relationships
    public function conversations()
    {
        return $this->belongsToMany(Conversation::class, 'conversation_participants')
                    ->withPivot(['joined_at', 'last_read_at', 'is_active'])
                    ->withTimestamps();
    }

    public function sentMessages()
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    public function conversationParticipants()
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function sentBroadcasts()
    {
        return $this->hasMany(BroadcastAnnouncement::class, 'sender_id');
    }
}
