<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Admin hanya melihat OLT yang diberikan eksplisit lewat pivot olt_user.
 * Tidak membatasi super admin, proses tanpa pengguna login, atau saat
 * saklar wilayah.enforce mati.
 *
 * @implements Scope<Model>
 */
class OltAccessScope implements Scope
{
    /**
     * @param  Builder<Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (! WilayahScope::enforced()) {
            return;
        }

        $user = Auth::user();
        if (! $user || $user->isSuperAdmin()) {
            return;
        }

        $builder->whereIn(
            $model->qualifyColumn('id'),
            fn ($query) => $query->select('olt_id')->from('olt_user')->where('user_id', $user->id),
        );
    }
}
