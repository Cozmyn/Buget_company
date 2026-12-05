<?php
namespace App\Domain\Finance;

use App\Models\Company;
use App\Support\CompanyContext;
use Illuminate\Support\Facades\DB;

/** Laravel scoped lifetime: one snapshot per authenticated company per request.
 * Never caches authorization, identity, or an entire model.
 */
final class CompanyFinanceRules
{
    private array $rules=[];
    public function current(): array {
        $company=app(CompanyContext::class)->requireId();
        // Within write transactions, use the transaction's current snapshot, not
        // a pre-lock value. The transaction boundary invalidates its old cache.
        if(!isset($this->rules[$company])){
            $row=Company::query()->select('statistical_basis','income_recognition')->findOrFail($company);
            $this->rules[$company]=['basis'=>$row->statistical_basis,'recognition'=>$row->income_recognition];
        }
        return $this->rules[$company];
    }
    public function forget(int $company): void {unset($this->rules[$company]);}
}
