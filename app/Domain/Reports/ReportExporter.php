<?php
namespace App\Domain\Reports;

use App\Support\MinorMoney;
use Dompdf\{Dompdf,Options};
use PhpOffice\PhpSpreadsheet\{Spreadsheet,Cell\Coordinate,Cell\DataType,Writer\Xlsx};
use PhpOffice\PhpSpreadsheet\Style\{Alignment,Fill};

final class ReportExporter
{
    public static function display(mixed $value,string $type): string {
        if($value===null)return '—';
        if($type==='money'||$type==='minor')return str_replace(' lei','',MinorMoney::format($value));
        if($type==='percent')return number_format($value,1,',','.').'%';
        return (string)$value;
    }
    private function writeCell($sheet,string $cell,mixed $value,string $type): void {
        if($value===null)return;
        if(in_array($type,['money','minor'],true)){
            // Excel has only 15 significant decimal digits. Preserve exceptional sums
            // exactly as text rather than silently rounding away bani.
            if(abs($value)>999999999999999){
                $sheet->setCellValueExplicit($cell,self::display($value,$type),DataType::TYPE_STRING);
            }else{
                $sheet->setCellValueExplicit($cell,$value/100,DataType::TYPE_NUMERIC);
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0.00;[Red]-#,##0.00;0.00');
            }
        }elseif($type==='percent'){
            $sheet->setCellValueExplicit($cell,$value/100,DataType::TYPE_NUMERIC);
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('0.0%;[Red]-0.0%');
        }else{
            // Explicit strings prevent formula injection via invoice numbers, names etc.
            $sheet->setCellValueExplicit($cell,(string)$value,DataType::TYPE_STRING);
        }
    }
    public function workbook(array $data): Spreadsheet {
        $book=new Spreadsheet();
        $book->getProperties()->setCreator('Buget Company')->setTitle($data['title']);
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
        foreach($data['sections'] as $index=>$section){
            $sheet=$index===0?$book->getActiveSheet():$book->createSheet();
            $sheet->setTitle(mb_substr($section['title'],0,31));
            $last=Coordinate::stringFromColumnIndex(count($section['columns']));
            foreach([$data['company'],$data['title'],$data['context'],$data['note'].' Valori peste precizia Excel sunt păstrate ca text exact.'] as $i=>$text){
                $row=$i+1;$sheet->mergeCells('A'.$row.':'.$last.$row);$this->writeCell($sheet,'A'.$row,$text,'text');
            }
            $sheet->getStyle('A1:'.$last.'2')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('1E3A8A');
            $sheet->getStyle('A3:'.$last.'4')->getAlignment()->setWrapText(true);
            $sheet->getRowDimension(3)->setRowHeight(30);$sheet->getRowDimension(4)->setRowHeight(42);
            foreach($section['columns'] as $i=>$column){
                $letter=Coordinate::stringFromColumnIndex($i+1);$this->writeCell($sheet,$letter.'6',$column['label'],'text');
                $sheet->getColumnDimension($letter)->setWidth($column['type']==='text'?28:19);
            }
            $sheet->getStyle('A6:'.$last.'6')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E3A8A');
            $sheet->getStyle('A6:'.$last.'6')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $sheet->getStyle('A6:'.$last.'6')->getAlignment()->setWrapText(true);$sheet->getRowDimension(6)->setRowHeight(30);
            $r=7;
            foreach($section['rows'] as $row){
                foreach($section['columns'] as $i=>$column)$this->writeCell($sheet,Coordinate::stringFromColumnIndex($i+1).$r,$row[$i]??null,$column['type']);
                if($r%2===0)$sheet->getStyle('A'.$r.':'.$last.$r)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
                $r++;
            }
            $sheet->setAutoFilter('A6:'.$last.max(6,$r-1));
            if($section['total']!==null){
                foreach($section['columns'] as $i=>$column)$this->writeCell($sheet,Coordinate::stringFromColumnIndex($i+1).$r,$section['total'][$i]??null,$column['type']);
                $sheet->getStyle('A'.$r.':'.$last.$r)->getFont()->setBold(true);
                $sheet->getStyle('A'.$r.':'.$last.$r)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EAF0FC');
            }
            $sheet->getStyle('A7:'.$last.max(7,$r))->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
            $sheet->freezePane('B7');
        }
        $book->setActiveSheetIndex(0);
        return $book;
    }
    public function xlsx(array $data): string {
        $book=$this->workbook($data);$path=tempnam(sys_get_temp_dir(),'buget-xlsx-');
        if($path===false)throw new \RuntimeException('Nu se poate crea fișierul temporar.');
        try{
            (new Xlsx($book))->save($path);$bytes=file_get_contents($path);
            if($bytes===false)throw new \RuntimeException('Export Excel nereușit.');
            return $bytes;
        }finally{$book->disconnectWorksheets();@unlink($path);}
    }
    /** RFC-style quoted semicolon CSV, UTF-8 BOM, exact decimal amounts.
     * Text from users is neutralized against spreadsheet formula injection.
     */
    public function csv(array $data): string {
        $out=fopen('php://temp/maxmemory:1048576','w+b');
        if(!$out)throw new \RuntimeException('Nu se poate crea exportul CSV.');
        $safe=static fn($value)=>preg_match('/\A[\p{Z}\x00-\x20]*[=+\-@]|\A[\t\r\n]/u',(string)$value)?"'".(string)$value:(string)$value;
        try{
            fwrite($out,"\xEF\xBB\xBF");
            foreach([$data['company'],$data['title'],$data['context'],$data['note']] as $line)fputcsv($out,[$safe($line)],';','"','');
            foreach($data['sections'] as $section){
                fputcsv($out,[],';','"','');fputcsv($out,[$safe($section['title'])],';','"','');
                fputcsv($out,array_column($section['columns'],'label'),';','"','');
                $write=function(array $row)use($section,$out,$safe){
                    $values=[];foreach($section['columns'] as $i=>$col){
                        $v=$row[$i]??null;
                        $values[]=$v===null?'':match($col['type']){
                            'money','minor'=>str_replace('.','',self::display($v,$col['type'])),
                            'percent'=>self::display($v,'percent'),
                            default=>$safe($v),
                        };
                    }fputcsv($out,$values,';','"','');
                };
                foreach($section['rows'] as $row)$write($row);
                if($section['total']!==null)$write($section['total']);
            }
            rewind($out);$bytes=stream_get_contents($out);
            if($bytes===false)throw new \RuntimeException('Export CSV nereușit.');
            return $bytes;
        }finally{fclose($out);}
    }

    public function pdf(array $data): string {
        $options=new Options();$options->setDefaultFont('DejaVu Sans');$options->setTempDir(storage_path('framework/cache'));$options->setFontCache(storage_path('framework/cache'));$options->setIsRemoteEnabled(false);$options->setIsPhpEnabled(false);$options->setIsJavascriptEnabled(false);
        $pdf=new Dompdf($options);$pdf->loadHtml(view('reports.export-pdf',['data'=>$data])->render(),'UTF-8');
        $wide=max(array_map(fn($s)=>count($s['columns']),$data['sections']))>10;
        $pdf->setPaper($wide?'A3':'A4','landscape');$pdf->render();return $pdf->output();
    }
}
