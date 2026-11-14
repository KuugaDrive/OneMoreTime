<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Cashless;
use Illuminate\Auth\Access\Response;

class CashlessPolicy
{
    /**
     * Boleh melihat list transaksi
     */
    public function viewAny(User $user): Response
    {
        return Response::allow();
    }

    /**
     * Boleh mengedit transaksi cashless (Hanya Owner)
     */
    public function update(User $user, Cashless $cashless): Response
    {
        if ($user->isOwner()) {
            return Response::allow();
        }

        return Response::deny('Anda tidak berwenang melakukan aksi ini.');
    }

    /**
     * Boleh menghapus transaksi cashless (Hanya Owner)
     */
    public function delete(User $user, Cashless $cashless): Response
    {
        if ($user->isOwner()) {
            return Response::allow();
        }

        return Response::deny('Anda tidak berwenang melakukan aksi ini.');
    }
}
