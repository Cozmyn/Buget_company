import ApexCharts from 'apexcharts';
window.ApexCharts = ApexCharts;
window.budgetChartOptions = {
  chart:{fontFamily:'Inter, sans-serif',toolbar:{show:false},animations:{enabled:false},foreColor:'#52647A'},
  colors:['#CBD5E1','#1E3A8A','#16A34A','#EA580C','#DC2626'],
  grid:{borderColor:'#E2E8F0',strokeDashArray:4},
  stroke:{width:2.5,curve:'straight'},
  dataLabels:{enabled:false},
  tooltip:{y:{formatter:value=>new Intl.NumberFormat('ro-RO',{style:'currency',currency:'RON'}).format(value)}},
  noData:{text:'Nu există date pentru perioada selectată.'}
};

/** Stage 1: the only chart is the verified expense data contract. */
window.budgetExpenseChart = function(data, income = false) {
  let chart = null;
  const months = ['Ian','Feb','Mar','Apr','Mai','Iun','Iul','Aug','Sep','Oct','Nov','Dec'];
  const currency = new Intl.NumberFormat('ro-RO',{minimumFractionDigits:2,maximumFractionDigits:2});
  const axis = new Intl.NumberFormat('ro-RO',{notation:'compact',maximumFractionDigits:1});
  return {
    init() {
      chart = new ApexCharts(this.$refs.plot,{
        ...window.budgetChartOptions,
        chart:{...window.budgetChartOptions.chart,type:'bar',height:income?220:340},
        series:[{name:'Buget',data:data.planned},{name:'Realizat',data:data.actual}],
        colors:['#CBD5E1',income?'#16A34A':'#1E3A8A'],
        plotOptions:{bar:{columnWidth:'66%',borderRadius:3}},
        stroke:{width:0},legend:{show:false},
        xaxis:{categories:months,axisBorder:{show:false},axisTicks:{show:false},title:{text:'Luna'}},
        yaxis:{title:{text:'Lei'},labels:{formatter:v=>axis.format(v/100)}},
        tooltip:{shared:true,intersect:false,y:{formatter:v=>currency.format(v/100)+' lei'}},
        annotations:data.month?{xaxis:[{x:months[data.month-1],borderColor:'#1E3A8A',label:{text:'Luna selectată',style:{background:'#1E3A8A',color:'#fff'}}}]}:{},
        responsive:[{breakpoint:767,options:{chart:{height:income?200:280},plotOptions:{bar:{columnWidth:'85%'}},xaxis:{labels:{rotate:-45,rotateAlways:true}}}}]
      });
      chart.render();
    },
    destroy() { if (chart) chart.destroy(); chart=null; }
  };
};


/* Exact integer client totals for the editable grid; server validates again on save. */
window.budgetGrid = function () {
  const maxCell=999999999999n;
  const parse = raw => {
    let v=String(raw).trim();
    if(v==='')return 0n;
    if(/^[0-9]{1,3}(?:\.[0-9]{3})+,[0-9]+$/.test(v))v=v.replace(/\./g,'');
    const m=/^([0-9]+)(?:[.,]([0-9]+))?$/.exec(v);
    if(!m)return null;
    const frac=m[2]||'';
    const value=BigInt(m[1])*100n+BigInt(frac.slice(0,2).padEnd(2,'0'))+(frac.length>2&&frac[2]>='5'?1n:0n);
    return value<=maxCell?value:null;
  };
  const display = value => {
    const s=value.toString().padStart(3,'0');
    return s.slice(0,-2).replace(/\B(?=(\d{3})+(?!\d))/g,'.')+','+s.slice(-2);
  };
  return {
    dirty:false,
    navHandler:null,
    unloadHandler:null,
    init() {
      this.navHandler=e=>{if(this.dirty&&!window.confirm('Ai modificări nesalvate. Renunți la ele?'))e.preventDefault();};
      this.unloadHandler=e=>{if(this.dirty){e.preventDefault();e.returnValue='';}};
      document.addEventListener('livewire:navigate',this.navHandler);
      window.addEventListener('beforeunload',this.unloadHandler);
      this.$nextTick(()=>this.refresh());
    },
    destroy(){
      document.removeEventListener('livewire:navigate',this.navHandler);
      window.removeEventListener('beforeunload',this.unloadHandler);
    },
    refresh(){
      this.dirty=this.$el.dataset.serverDirty==='1';
      this.recalculate();
    },
    recalculate(){
      const totals=new Map(), invalid=new Set();
      const add=(key,value)=>{
        if(value===null){invalid.add(key);return;}
        totals.set(key,(totals.get(key)||0n)+value);
      };
      this.$el.querySelectorAll('[data-budget-cell]').forEach(el=>{
        const value=parse(el.value);
        el.classList.toggle('invalid',value===null);
        el.setAttribute('aria-invalid',value===null?'true':'false');
        const {group,row,monthIndex}=el.dataset;
        ['r:'+row,'g:'+group+':'+monthIndex,'g:'+group+':annual','t:'+monthIndex,'t:annual'].forEach(key=>add(key,value));
      });
      const write=(selector,attr,prefix)=>this.$el.querySelectorAll(selector).forEach(el=>{
        const key=prefix+el.dataset[attr];
        el.textContent=invalid.has(key)?'—':display(totals.get(key)||0n);
      });
      write('[data-row-total]','rowTotal','r:');
      write('[data-group-total]','groupTotal','g:');
      write('[data-grand-total]','grandTotal','t:');
    },
    changed(e){if(e.target.matches('[data-budget-cell]')){this.dirty=true;this.recalculate();}}
  };
};


/** All charts consume integer bani. Scaling is exclusively presentation, not accounting. */
window.financialChart = function(data, height=330) {
  let chart=null;
  const axis=new Intl.NumberFormat('ro-RO',{notation:'compact',maximumFractionDigits:1});
  const money=new Intl.NumberFormat('ro-RO',{minimumFractionDigits:2,maximumFractionDigits:2});
  const fmt=v=>money.format(v/100)+' lei';
  const short=s=>String(s).length>30?String(s).slice(0,28)+'…':String(s);
  const leaf=s=>short(String(s).split(' / ').at(-1));
  const rowLabel=s=>{const t=leaf(s);return t.length>22?t.slice(0,20)+'…':t;};
  // Never insert database-controlled labels directly into tooltip HTML.
  const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
  return {
    init(){
      const horizontal=!!data.horizontal;
      const waterfall=data.type==='waterfall';
      const series=waterfall?[{name:'Abatere',data:data.steps.map(s=>({x:s.name,y:[Math.min(s.from,s.to),Math.max(s.from,s.to)],fillColor:s.color}))}]:horizontal?data.series.map(s=>({...s,data:s.data.map((v,i)=>({x:data.categories[i],y:v}))})):data.series;
      const dual=!!data.cumulativeAxis;
      const axisLabels={formatter:v=>axis.format(Number(v)/100)};
      const valueAxes=dual?[
        {seriesName:data.series.filter(s=>s.type!=='line').map(s=>s.name),title:{text:'Lunar (lei)'},labels:axisLabels,forceNiceScale:true},
        {seriesName:'Profit cumulat',opposite:true,title:{text:'Cumulat (lei)'},labels:axisLabels,forceNiceScale:true}
      ]:{title:{text:'Lei'},labels:axisLabels};
      chart=new ApexCharts(this.$refs.plot,{
        ...window.budgetChartOptions,
        chart:{...window.budgetChartOptions.chart,type:waterfall?'rangeBar':data.type,height:height,stacked:false,parentHeightOffset:0},
        series,colors:waterfall?['#1E3A8A']:data.colors,
        grid:{...window.budgetChartOptions.grid,padding:horizontal?{left:16,right:8}:{}},
        legend:{show:false},
        plotOptions:{bar:{horizontal,columnWidth:'68%',barHeight:'65%',borderRadius:3,rangeBarGroupRows:false}},
        stroke:{width:waterfall?0:data.series.map(s=>s.type==='line'?2.5:0),curve:'straight'},
        markers:{size:0},
        xaxis:horizontal?{categories:data.categories,labels:axisLabels,title:{text:'Lei'},axisBorder:{show:false}}:{
          ...(waterfall?{}:{categories:data.categories}),
          labels:{rotate:-35,rotateAlways:waterfall,trim:true,hideOverlappingLabels:true,formatter:v=>waterfall?leaf(v):short(v)},axisBorder:{show:false},axisTicks:{show:false}
        },
        yaxis:horizontal?{labels:{minWidth:128,maxWidth:165,formatter:v=>rowLabel(v)}}:valueAxes,
        tooltip:waterfall?{shared:false,intersect:true,custom:({dataPointIndex})=>{
          const s=data.steps[dataPointIndex];
          if(!s)return '';
          return '<div class="waterfall-tooltip"><strong>'+esc(s.name)+'</strong><div>Valoare: '+esc(fmt(s.delta))+'</div><div>De la '+esc(fmt(s.from))+' la '+esc(fmt(s.to))+'</div></div>';
        }}:{shared:!horizontal,intersect:horizontal,y:{formatter:fmt},x:{formatter:(_,opts)=>esc(data.categories[opts?.dataPointIndex]??'')}},
        annotations:data.month&&!waterfall&&!horizontal?{xaxis:[{x:data.categories[data.month-1],borderColor:'#1E3A8A',label:{text:'Luna selectată',style:{background:'#1E3A8A',color:'#fff'}}}]}:{},
        responsive:[{breakpoint:767,options:{chart:{height:Math.min(height,300)},xaxis:horizontal?{labels:axisLabels}:{labels:{rotate:-45,rotateAlways:true}},...(horizontal?{yaxis:{labels:{minWidth:110,maxWidth:120,formatter:v=>{const t=rowLabel(v);return t.length>17?t.slice(0,15)+'…':t;}}}}:{} )}}]
      });
      chart.render();
    },
    destroy(){if(chart)chart.destroy();chart=null;}
  };
};
