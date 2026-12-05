<!doctype html>
<html lang="ro"><head><meta charset="utf-8"><title>{{ $data['title'] }}</title>
<style>
@page{margin:28px 30px 34px}body{font-family:DejaVu Sans,sans-serif;color:#0f172a;font-size:9px;line-height:1.45}h1{font-size:19px;color:#1e3a8a;margin:5px 0 6px}h2{font-size:13px;margin:17px 0 8px}p{margin:5px 0;color:#475569}.company{font-size:12px;font-weight:bold;color:#1e3a8a}.meta{border-bottom:1px solid #cbd5e1;padding-bottom:12px}table{width:100%;border-collapse:collapse;table-layout:fixed;margin:8px 0 16px}thead{display:table-header-group}tr{page-break-inside:avoid}th,td{padding:7px 5px;text-align:left;overflow-wrap:break-word;word-wrap:break-word;vertical-align:top}th{background:#1e3a8a;color:#fff;font-size:8.5px}td{border-bottom:1px solid #e2e8f0}tbody tr:nth-child(even){background:#f8fafc}.number{text-align:right;font-size:8.5px}.total td{background:#eaf0fc;color:#1e3a8a;font-weight:bold;border:0}.next{page-break-before:always}.footer{position:fixed;bottom:-20px;left:0;right:0;font-size:8px;color:#64748b;border-top:1px solid #e2e8f0;padding-top:5px}
</style></head>
<body><div class="footer">Buget Company · Raport statistic intern · {{ $data['company'] }}</div>
<div class="meta"><div class="company">{{ $data['company'] }}</div><h1>{{ $data['title'] }}</h1><p>{{ $data['context'] }}</p><p>{{ $data['note'] }}</p><p>Generat la {{ now()->format('d.m.Y H:i') }} · Sume în lei, dacă nu este specificată altă monedă.</p></div>
@foreach($data['sections'] as $section)
    <h2 @if(!$loop->first)class="next"@endif>{{ $section['title'] }}</h2>
    <table><thead><tr>@foreach($section['columns'] as $column)<th @if($column['type']!=='text')class="number"@endif>{{ $column['label'] }}</th>@endforeach</tr></thead>
    <tbody>
        @forelse($section['rows'] as $row)
            <tr>@foreach($section['columns'] as $i=>$column)<td @if($column['type']!=='text')class="number"@endif>{{ \App\Domain\Reports\ReportExporter::display($row[$i]??null,$column['type']) }}</td>@endforeach</tr>
        @empty<tr><td colspan="{{ count($section['columns']) }}">Nu există date pentru această selecție.</td></tr>@endforelse
        @if($section['total']!==null)<tr class="total">@foreach($section['columns'] as $i=>$column)<td @if($column['type']!=='text')class="number"@endif>{{ \App\Domain\Reports\ReportExporter::display($section['total'][$i]??null,$column['type']) }}</td>@endforeach</tr>@endif
    </tbody></table>
@endforeach
</body></html>
