<?php

namespace App\Models;

use App\Models\Concerns\ResolvesRouteBindingWithinAccount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use HasFactory;
    use SoftDeletes;
    use ResolvesRouteBindingWithinAccount;

    /**
     * account_id is deliberately not fillable: it is always set through
     * the Account relationship (Auth::user()->account->organizations()).
     */
    protected $fillable = [
        'name', 'email', 'phone', 'address', 'city', 'region', 'country', 'postal_code',
    ];

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function scopeFilter($query, array $filters)
    {
        $query->when($filters['search'] ?? null, function ($query, $search) {
            $query->where('name', 'like', '%'.$search.'%');
        })->when($filters['trashed'] ?? null, function ($query, $trashed) {
            if ($trashed === 'with') {
                $query->withTrashed();
            } elseif ($trashed === 'only') {
                $query->onlyTrashed();
            }
        });
    }
}
