<?php
namespace App\Domain\Finance;


/** One company rule for all budget/actual statistics; cash balances always use gross. */
final class StatisticalBasis
{
    public function mode(): string {
        return app(CompanyFinanceRules::class)->current()['basis'];
    }
    public function label(): string {return $this->mode()==='net'?'Net, fără TVA':'Brut, inclusiv TVA';}
    public function allocationColumn(): string {return $this->mode()==='net'?'net_amount_minor':'amount_minor';}
    public function amount(int $gross,int $tax): int {
        if($tax<0||$tax>$gross) throw new \InvalidArgumentException('TVA invalid.');
        return $this->mode()==='net'?$gross-$tax:$gross;
    }
    public function signedSql(string $table): string {
        if(!in_array($table,['expenses','incomes'],true)) throw new \InvalidArgumentException('Sursă statistică invalidă.');
        return DocumentType::signedAmountSql($table.'.amount_minor',$table.'.document_type',$this->mode()==='net'?$table.'.tax_minor':null);
    }
}
