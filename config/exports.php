<?php
return [
    // Conservative ceilings. Runtime limits may reduce them further.
    'rows'=>['xlsx'=>(int)env('EXPORT_XLSX_ROWS',1000),'pdf'=>(int)env('EXPORT_PDF_ROWS',120),'csv'=>(int)env('EXPORT_CSV_ROWS',3000)],
    'user_per_minute'=>(int)env('EXPORT_USER_PER_MINUTE',6),
    'company_per_minute'=>(int)env('EXPORT_COMPANY_PER_MINUTE',15),
];
