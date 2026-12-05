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
window.budgetExpenseChart = function(data) {
  let chart = null;
  const months = ['Ian','Feb','Mar','Apr','Mai','Iun','Iul','Aug','Sep','Oct','Nov','Dec'];
  const currency = new Intl.NumberFormat('ro-RO',{minimumFractionDigits:2,maximumFractionDigits:2});
  const axis = new Intl.NumberFormat('ro-RO',{notation:'compact',maximumFractionDigits:1});
  return {
    init() {
      chart = new ApexCharts(this.$refs.plot,{
        ...window.budgetChartOptions,
        chart:{...window.budgetChartOptions.chart,type:'bar',height:340},
        series:[{name:'Buget',data:data.planned},{name:'Realizat',data:data.actual}],
        colors:['#CBD5E1','#1E3A8A'],
        plotOptions:{bar:{columnWidth:'66%',borderRadius:3}},
        stroke:{width:0},legend:{show:false},
        xaxis:{categories:months,axisBorder:{show:false},axisTicks:{show:false},title:{text:'Luna'}},
        yaxis:{min:0,title:{text:'Lei'},labels:{formatter:v=>axis.format(v/100)}},
        tooltip:{shared:true,intersect:false,y:{formatter:v=>currency.format(v/100)+' lei'}},
        annotations:data.month?{xaxis:[{x:months[data.month-1],borderColor:'#1E3A8A',label:{text:'Luna selectată',style:{background:'#1E3A8A',color:'#fff'}}}]}:{},
        responsive:[{breakpoint:767,options:{chart:{height:280},plotOptions:{bar:{columnWidth:'85%'}},xaxis:{labels:{rotate:-45,rotateAlways:true}}}}]
      });
      chart.render();
    },
    destroy() { if (chart) chart.destroy(); chart=null; }
  };
};
