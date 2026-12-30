<?php

namespace App\Policies;

use App\Models\User;

class DplmentoringPolicy
{
    // Lihat daftar bimbingan: admin semua, PT miliknya (Dplmentoring::visibleTo)
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['admin', 'pt'], true);
    }

    // Kelola penugasan seluruh DPL (menu admin); jalur DPL tidak memakai policy ini
    public function manage(User $user): bool
    {
        return $user->role === 'admin';
    }
}
