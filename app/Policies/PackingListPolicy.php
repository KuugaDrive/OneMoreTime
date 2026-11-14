<?php

namespace App\Policies;

use App\Models\User;
use App\Models\PackingList;
use Illuminate\Auth\Access\Response;

class PackingListPolicy
{
    /**
     * Boleh melihat list transaksi
     */
    public function viewAny(User $user): Response
    {
        return Response::allow();
    }

    /**
     * Boleh mengedit packing list (Hanya Owner, Admin dilarang edit)
     */
    public function update(User $user, PackingList $pl): Response
    {
        if ($user->isOwner()) {
            return Response::allow();
        }

        return Response::deny('Anda tidak berwenang melakukan aksi ini.');
    }

    /**
     * Boleh menghapus packing list (Hanya Owner)
     */
    public function delete(User $user, PackingList $pl): Response
    {
        if ($user->isOwner()) {
            return Response::allow();
        }

        return Response::deny('Anda tidak berwenang melakukan aksi ini.');
    }
}
