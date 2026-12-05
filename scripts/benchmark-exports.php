<?php
// Synthetic worst-width rows only; run in isolated local/CI, not via a web URL.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!$app->environment('local','testing'))throw new LogicException('Benchmark permis doar local/testing.');
$format=$argv[1]??'';
if(!in_array($format,['xlsx','pdf','csv'],true))throw new InvalidArgumentException('xlsx, pdf sau csv');
$limit=app(\App\Domain\Reports\ExportLimits::class)->limits($format);
if(!$limit['rows'])throw new LogicException('Export indisponibil la limitele curente.');
$width=16;$rows=min($limit['rows'],intdiv($limit['cells'],$width));
$columns=[];for($i=0;$i<$width;$i++)$columns[]=['label'=>'Coloana '.$i,'type'=>$i<8?'text':'money'];
$values=[];for($i=0;$i<$rows;$i++)$values[]=[...array_fill(0,8,'Descriere sintetică / '.str_repeat('ș',40).' / '.$i),...array_fill(0,8,123456789)];
$data=['company'=>'Benchmark local','title'=>'Verificare resurse','context'=>'Date sintetice','note'=>'Nu reprezintă o promisiune pentru hosting.','sections'=>[['title'=>'Sinteză','columns'=>$columns,'rows'=>$values,'total'=>null]]];
app(\App\Domain\Reports\ExportLimits::class)->check($data,$format);
$t=microtime(true);$bytes=app(\App\Domain\Reports\ReportExporter::class)->{$format}($data);
echo json_encode(['format'=>$format,'memory_limit'=>ini_get('memory_limit'),'time_limit'=>ini_get('max_execution_time'),'rows'=>$rows,'columns'=>$width,'seconds'=>round(microtime(true)-$t,3),'peak_mib'=>round(memory_get_peak_usage(true)/1048576,2),'bytes'=>strlen($bytes)],JSON_UNESCAPED_UNICODE).PHP_EOL;
