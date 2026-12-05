<?php
namespace App\Policies;
use App\Models\CompanyRecord;
use App\Models\User;
use App\Support\CompanyContext;
final class FinancialRecordPolicy
{
    public function view(User $user,CompanyRecord $record): bool {
        return $user->id===auth()->id() && app(CompanyContext::class)->id()===(int)$record->company_id;
    }
    public function update(User $user,CompanyRecord $record): bool { return $this->view($user,$record); }
    public function delete(User $user,CompanyRecord $record): bool { return $this->view($user,$record); }
}
