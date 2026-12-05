@props(['columns','rows','total'=>null,'caption'=>null])
<div class="report-table-scroll" role="region" aria-label="{{ $caption??'Tabel detaliat' }}" tabindex="0">
    <table class="admin-table report-table">
        @if($caption)<caption class="sr-only">{{ $caption }}</caption>@endif
        <thead><tr>@foreach($columns as $column)<th scope="col" @class(['report-number'=>$column['type']!=='text'])>{{ $column['label'] }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr>@foreach($columns as $index=>$column)
                @php $value=$row[$index]??null; @endphp
                <td data-label="{{ $column['label'] }}" @class(['report-number'=>$column['type']!=='text','report-first'=>$index===0])>
                    @if($value===null) —
                    @elseif($column['type']==='money'){{ \App\Support\MinorMoney::format($value) }}
                    @elseif($column['type']==='percent'){{ number_format($value,1,',','.') }}%
                    @else{{ $value }}@endif
                </td>
            @endforeach</tr>
        @empty
            <tr><td colspan="{{ count($columns) }}" class="report-empty-row">Nu există date pentru această selecție.</td></tr>
        @endforelse
        </tbody>
        @if($total!==null)<tfoot><tr>@foreach($columns as $index=>$column)
            @php $value=$total[$index]??null; @endphp
            <td data-label="{{ $column['label'] }}" @class(['report-number'=>$column['type']!=='text'])>
                @if($value===null) —
                @elseif($column['type']==='money'){{ \App\Support\MinorMoney::format($value) }}
                @elseif($column['type']==='percent'){{ number_format($value,1,',','.') }}%
                @else{{ $value }}@endif
            </td>
        @endforeach</tr></tfoot>@endif
    </table>
</div>
