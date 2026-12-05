<?php
namespace App\Domain\Documents;

use App\Support\CompanyContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Storage,Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PrivateDocuments
{
    public const DISK='private_documents';

    public function belongsToCompany(?string $path): bool {
        $id=app(CompanyContext::class)->requireId();
        return $path!==null && preg_match('~\Acompanies/'.$id.'/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.(pdf|jpg|jpeg|png|webp)\z~D',$path)===1;
    }

    public function validatePath(?string $path): void {
        if($path!==null && !$this->belongsToCompany($path)) {
            throw ValidationException::withMessages(['attachment'=>'Calea documentului nu este validă pentru această companie.']);
        }
    }

    /** Stage 4/5 upload actions must authorize the target record before calling store. */
    public function store(UploadedFile $file): string {
        Validator::make(['attachment'=>$file],['attachment'=>'required|file|mimes:pdf,jpg,jpeg,png,webp|max:10240'])->validate();
        $extension=match($file->getMimeType()) {
            'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp',
            default=>throw ValidationException::withMessages(['attachment'=>'Tip de fișier neacceptat.']),
        };
        $dir='companies/'.app(CompanyContext::class)->requireId();
        $path=$file->storeAs($dir,Str::uuid().'.'.$extension,self::DISK);
        if(!is_string($path)) throw new \RuntimeException('Documentul nu a putut fi salvat.');
        $this->validatePath($path);
        return $path;
    }
}
