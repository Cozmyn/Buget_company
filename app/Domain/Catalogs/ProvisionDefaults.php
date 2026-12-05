<?php
namespace App\Domain\Catalogs;
use Illuminate\Support\Facades\DB;

/** Trusted provisioning only: called within registration or a migration, never by client input. */
final class ProvisionDefaults
{
    public function forNewCompany(int $companyId): void {
        foreach(['income_categories'=>DefaultTaxonomy::INCOME,'expense_categories'=>DefaultTaxonomy::EXPENSE] as $table=>$groups) {
            foreach($groups as $group=>$children) {
                $parent=$this->findOrCreate($table,$companyId,$group,null);
                foreach($children as $child) $this->findOrCreate($table,$companyId,$child,$parent);
            }
        }
    }
    private function findOrCreate(string $table,int $companyId,string $name,?int $parent): int {
        $found=DB::table($table)->where('company_id',$companyId)->where('name',$name)->where('parent_id',$parent)->value('id');
        if($found!==null) return (int)$found;
        // Reuse a pre-existing ungrouped leaf on upgrade, preserving its financial references.
        if($parent!==null) {
            $id=DB::table($table)->where('company_id',$companyId)->where('name',$name)->whereNull('parent_id')->value('id');
            if($id!==null && !DB::table($table)->where('company_id',$companyId)->where('parent_id',$id)->exists()) {
                DB::table($table)->where('company_id',$companyId)->where('id',$id)->update(['parent_id'=>$parent,'updated_at'=>now()]);
                return (int)$id;
            }
        }
        return DB::table($table)->insertGetId(['company_id'=>$companyId,'name'=>$name,'parent_id'=>$parent,'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
    }
}
