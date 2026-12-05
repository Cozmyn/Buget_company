<?php
namespace App\Http\Controllers;

use App\Domain\Reports\{ExportDataset,ReportExporter,ReportSelection};
use App\Support\{CompanyContext,Period};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ReportExportController
{
    public function __invoke(Request $request,string $format,ExportDataset $dataset,ReportExporter $exporter) {
        app(CompanyContext::class)->requireId();
        abort_unless(in_array($format,['xlsx','pdf'],true),404);
        $validator=\Illuminate\Support\Facades\Validator::make($request->all(),[
            'report'=>['required',Rule::in([...array_keys(ReportSelection::REPORTS),...ExportDataset::REGISTERS])],
            'year'=>'required|integer|min:2000|max:2100','month'=>['required',Rule::in(['all',...array_map('strval',range(1,12))])],
            'filters'=>'nullable|array','sort'=>'nullable|string|max:30','direction'=>'nullable|in:asc,desc',
        ]);
        if($validator->fails())abort(422,'Selecția raportului nu este validă.');
        $v=$validator->validated();
        $period=new Period((int)$v['year'],$v['month']==='all'?null:(int)$v['month']);
        $filters=in_array($v['report'],ExportDataset::REGISTERS,true)?($v['filters']??[]):$request->only(['kind','department','center','category','supplier','status','dimension']);
        try{
            $data=DB::transaction(fn()=>$dataset->build($v['report'],$period,$filters,$v['sort']??'date',$v['direction']??'desc'));
        }catch(\Illuminate\Validation\ValidationException $e){
            // A direct download URL must fail closed instead of showing an unrelated redirect.
            abort(422,$e->validator->errors()->first());
        }
        // Large PDFs are rejected explicitly rather than exhausting cPanel memory.
        if($format==='pdf'&&array_sum(array_map(fn($s)=>count($s['rows']),$data['sections']))>2500)abort(422,'PDF: restrânge selecția la maximum 2.500 poziții. Exportul Excel acceptă până la 10.000.');
        $bytes=$format==='xlsx'?$exporter->xlsx($data):$exporter->pdf($data);
        $filename='buget-'.$v['report'].'-'.$period->year.($period->month?sprintf('-%02d',$period->month):'').'.'.$format;
        return response($bytes,200,[
            'Content-Type'=>$format==='xlsx'?'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet':'application/pdf',
            'Content-Disposition'=>'attachment; filename="'.$filename.'"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
        ]);
    }
}
