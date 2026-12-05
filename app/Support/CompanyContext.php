<?php
namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Server-owned context. Never resolve a tenant from a request, URL or Livewire property. */
final class CompanyContext
{
    public function id(): ?int {
        $user=Auth::id();
        if ($user===null) return null;
        $id=DB::table('company_users')->where('user_id',$user)->value('company_id');
        return $id===null?null:(int)$id;
    }
    public function requireId(): int {
        return $this->id() ?? throw new AuthorizationException('Nu ai acces la o companie.');
    }
    public function isAdmin(): bool {
        $user=Auth::id();
        return $user!==null && DB::table('company_users')->where('user_id',$user)->where('role','admin')->exists();
    }
}
