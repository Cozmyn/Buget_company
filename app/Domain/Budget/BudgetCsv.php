<?php
namespace App\Domain\Budget;

use Illuminate\Validation\ValidationException;

final class BudgetCsv
{
    public const HEADER=['categorie_id','categorie','ian','feb','mar','apr','mai','iun','iul','aug','sep','oct','noi','dec'];

    public function import(string $content,array $snapshot,array $draft): array {
        if(strlen($content)>1048576 || !mb_check_encoding($content,'UTF-8')) $this->fail('Fișierul trebuie să fie CSV UTF-8, de maximum 1 MB.');
        $stream=fopen('php://temp','w+');
        fwrite($stream,preg_replace('/^\xEF\xBB\xBF/','',$content)); rewind($stream);
        $seen=[]; $row=1;
        try {
            if(fgetcsv($stream,0,';','"','')!==self::HEADER) $this->fail('Antet CSV incorect. Folosește modelul descărcat și separatorul punct și virgulă.');
            while(($values=fgetcsv($stream,0,';','"',''))!==false) {
                ++$row;
                if($values===[null]) continue;
                if($row>1001 || count($values)!==14 || !ctype_digit($values[0])) $this->fail("Linia $row: structură CSV invalidă.");
                $key='c'.(int)$values[0];
                if(isset($seen[$key]) || !($snapshot['editable'][$key]??false)) $this->fail("Linia $row: categorie duplicată, inactivă sau din altă companie.");
                $seen[$key]=true;
                foreach(range(1,12) as $month) {
                    try { $value=BudgetAmounts::parse($values[$month+1]); }
                    catch(ValidationException) { $this->fail("Linia $row, luna $month: sumă invalidă."); }
                    if(in_array($month,$snapshot['closed'],true) && $value!==BudgetAmounts::parse($snapshot['cells'][$key][$month])) $this->fail("Linia $row: luna $month este închisă.");
                    $draft[$key][$month]=BudgetAmounts::input($value);
                }
            }
        } finally { fclose($stream); }
        if(!$seen) $this->fail('Fișierul nu conține linii bugetare.');
        return $draft;
    }
    public function template(array $snapshot,array $draft): string {
        $stream=fopen('php://temp','w+'); fwrite($stream,"\xEF\xBB\xBF");
        fputcsv($stream,self::HEADER,';','"','');
        foreach($snapshot['groups'] as $group) foreach($group['rows'] as $row) {
            if(!$row['active']) continue;
            $label=$row['name'];
            if(preg_match('/^[\s]*[=+\-@]/u',$label)) $label="'".$label;
            $data=[$row['id'],$label];
            foreach(range(1,12) as $month) $data[]=$draft[$row['key']][$month]??'';
            fputcsv($stream,$data,';','"','');
        }
        rewind($stream); $content=stream_get_contents($stream); fclose($stream);
        return $content;
    }
    private function fail(string $message): never {
        throw ValidationException::withMessages(['budget'=>$message]);
    }
}
