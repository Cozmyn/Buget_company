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
