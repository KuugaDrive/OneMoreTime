<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Cashless;
use Illuminate\Auth\Access\Response;
use Carbon\Carbon;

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
     * Boleh mengedit transaksi cashless
     */
    public function update(User $user, Cashless $cashless): Response
    {
        if ($user->isOwner()) {
            return Response::allow();
        }

        if ($user->isAdmin()) {
            // Cek apakah cabang transaksi sesuai dengan cabang admin
            if ($cashless->id_cab !== $user->id_cab) {
                return Response::deny('Anda tidak berwenang melakukan aksi ini.');
            }

            // Cek apakah dibuat hari ini di timezone Asia/Jakarta
            $createdAt = $cashless->created_at ? $cashless->created_at->copy()->timezone('Asia/Jakarta') : Carbon::now('Asia/Jakarta');
            $today = Carbon::now('Asia/Jakarta');

            if ($createdAt->toDateString() !== $today->toDateString()) {
                return Response::deny('Transaksi Cashless hanya dapat diubah pada hari yang sama saat dibuat. Hubungi Owner.');
            }

            return Response::allow();
        }

        return Response::deny('Anda tidak berwenang melakukan aksi ini.');
    }

    /**
     * Boleh menghapus transaksi cashless
     */
    public function delete(User $user, Cashless $cashless): Response
    {
        if ($user->isOwner()) {
            return Response::allow();
        }

        return Response::deny('Anda tidak berwenang melakukan aksi ini.');
    }
}
