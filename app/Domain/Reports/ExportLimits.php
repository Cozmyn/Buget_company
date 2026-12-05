<?php
namespace App\Domain\Reports;

use Illuminate\Validation\ValidationException;

final class ExportLimits
{
    /** Configured process limits, not the total memory/account quota of a shared host. */
    public static function bytes(string $value): int {
        $value=trim($value);
        if($value==='-1')return -1;
        if(!preg_match('/\A(\d+)\s*([KMG]?)\z/i',$value,$m))return 0;
        return (int)$m[1]*match(strtoupper($m[2])){'K'=>1024,'M'=>1048576,'G'=>1073741824,default=>1};
    }
    public function limits(string $format,?string $memory=null,?int $seconds=null): array {
        $bytes=self::bytes($memory??(string)ini_get('memory_limit'));
        $mb=$bytes===-1?256:intdiv($bytes,1048576);
        $seconds??=(int)ini_get('max_execution_time');
        // Reserve headroom for Laravel, DB models, rendering, and other request allocations.
        $scale=$mb<128?0.25:($mb<256?0.5:1);
        if($seconds>0&&$seconds<25)$scale*=0.5;
        $maximum=match($format){'xlsx'=>1000,'pdf'=>120,'csv'=>3000,default=>throw new \InvalidArgumentException('Format invalid.')};
        $cells=match($format){'xlsx'=>16000,'pdf'=>1920,'csv'=>48000};
        $rows=(int)floor(min($maximum,max(0,(int)config('exports.rows.'.$format,$maximum)))*$scale);
        if($format!=='csv'&&$mb<96)$rows=0;
        if($mb<64)$rows=0;
        return ['rows'=>$rows,'cells'=>(int)floor($cells*$scale)];
    }
    public function check(array $data,string $format): void {
        $limits=$this->limits($format);$rows=0;$cells=0;
        foreach($data['sections'] as $s){$count=count($s['rows']);$rows+=$count;$cells+=$count*count($s['columns']);}
        if(!$limits['rows']||$rows>$limits['rows']||$cells>$limits['cells'])
            throw ValidationException::withMessages(['export'=>$this->message($format,$limits['rows'])]);
    }
    public function message(string $format,int $rows): string {
        return 'Export '.strtoupper($format).': limita curentă este '.$rows.' poziții și un plafon de celule. Restrânge perioada/filtrele'.($format!=='csv'?' sau folosește CSV.':'.').' Nu se trunchiază date.';
    }
}
