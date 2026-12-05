<?php
namespace App\Http\Controllers;

use App\Domain\Reports\{ExportDataset,ReportExporter,ReportSelection,ExportLimits};
use App\Support\{CompanyContext,Period};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Cache};
use Illuminate\Validation\Rule;

final class ReportExportController
{
    public function __invoke(Request $request,string $format,ExportDataset $dataset,ReportExporter $exporter,ExportLimits $limits) {
        $company=app(CompanyContext::class)->requireId();
        abort_unless(in_array($format,['xlsx','pdf','csv'],true),404);
        $validator=\Illuminate\Support\Facades\Validator::make($request->all(),[
            'report'=>['required',Rule::in([...array_keys(ReportSelection::REPORTS),...ExportDataset::REGISTERS])],
            'year'=>'required|integer|min:2000|max:2100','month'=>['required',Rule::in(['all',...array_map('strval',range(1,12))])],
            'filters'=>'nullable|array','sort'=>'nullable|string|max:30','direction'=>'nullable|in:asc,desc',
        ]);
        if($validator->fails())abort(422,'Selecția raportului nu este validă.');
        $v=$validator->validated();
        $period=new Period((int)$v['year'],$v['month']==='all'?null:(int)$v['month']);
        $filters=in_array($v['report'],ExportDataset::REGISTERS,true)?($v['filters']??[]):$request->only(['kind','department','center','category','supplier','status','dimension']);
        $cap=$limits->limits($format);
        abort_if($cap['rows']<1,422,$limits->message($format,$cap['rows']));
        $lock=Cache::lock('finance-export-company:'.$company,120);
        abort_unless($lock->get(),429,'Există deja un export în curs pentru companie. Încearcă din nou mai târziu.');
        try{
            $data=DB::transaction(fn()=>$dataset->build($v['report'],$period,$filters,$v['sort']??'date',$v['direction']??'desc',$cap['rows']));
            $limits->check($data,$format);
            $bytes=match($format){'xlsx'=>$exporter->xlsx($data),'pdf'=>$exporter->pdf($data),'csv'=>$exporter->csv($data)};
        }catch(\Illuminate\Validation\ValidationException $e){
            abort(422,$e->validator->errors()->first());
        }finally{$lock->release();}
        $filename='buget-'.$v['report'].'-'.$period->year.($period->month?sprintf('-%02d',$period->month):'').'.'.$format;
        return response($bytes,200,[
            'Content-Type'=>match($format){'xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','pdf'=>'application/pdf','csv'=>'text/csv; charset=UTF-8'},
            'Content-Disposition'=>'attachment; filename="'.$filename.'"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
        ]);
    }
}
