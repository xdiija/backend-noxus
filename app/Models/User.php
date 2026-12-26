<?php

namespace App\Models;

use App\Enums\Status;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\HasApiTokens;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'organization_id',
        'name',
        'email',
        'password',
        'status',
        'role_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        return [];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Summary of hasPermission
     *
     * @param  mixed  $menuKey  menu route without the leading slash (e.g. users, roles, menus)
     * @param  mixed  $permission  view - create - update
     */
    public function hasPermission($menuKey, $permission): bool
    {
        $method = 'User:hasPermission';
        $hashedSufix = md5("{$this->id}{$menuKey}{$permission}");
        $cacheKey = "{$method}:{$hashedSufix}";
        $hasPermission = Cache::get($cacheKey);

        if ($hasPermission === null) {
            $hasPermission = $this->role()
                ->where('roles.status', Status::ACTIVE->value)
                ->join('role_menu', 'roles.id', '=', 'role_menu.role_id')
                ->join('menus', 'menus.id', '=', 'role_menu.menu_id')
                ->where('menus.route', '/'.$menuKey)
                // Noxus-exclusive menus are never granted to non-noxus users, even
                // if role_menu says otherwise. Noxus bypasses CheckPermissions.
                ->where('menus.exclusive_noxus', false)
                ->where("role_menu.can_{$permission}", 1)
                ->exists();

            Cache::put($cacheKey, $hasPermission, now()->addHour());
        }
        Redis::sadd('user_permissions_keys', $cacheKey);

        return $hasPermission;
    }

    public static function forgetUserPermissionsCache()
    {
        $keys = Redis::smembers('user_permissions_keys');
        foreach ($keys as $cacheKey) {
            Cache::forget($cacheKey);
        }
        Redis::del('user_permissions_keys');
    }
}
