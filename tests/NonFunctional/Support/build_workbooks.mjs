import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

// Use the bundled artifact runtime. No dependency is installed into the application.
const runtime = process.env.KNF_ARTIFACT_ROOT || 'C:/Users/Meldian/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules';
const require = createRequire(path.join(runtime, '__knf_loader.cjs'));
const { Workbook, SpreadsheetFile } = require('@oai/artifact-tool');
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const output = path.join(root,'docs/testing/non-functional-security-performance');
const previewDir = path.join(root,'tests/NonFunctional/.local/workbook-previews');
await fs.mkdir(previewDir,{recursive:true});
const cases = JSON.parse(await fs.readFile(path.join(output,'case-results.json'),'utf8'));
const summary = JSON.parse(await fs.readFile(path.join(output,'summary.json'),'utf8'));
const keys = ['KNF02','KNF04','KNF07','KNF08'];
const checks=[];
function cell(sheet,address,value) { sheet.getRange(address).values=[[value]]; }
function formula(sheet,address,value) { sheet.getRange(address).formulas=[[value]]; }
function setup(sheet,title,end,rows) {
  sheet.showGridLines=false;
  const range=sheet.getRange(`A1:${end}${rows}`);
  range.format.font={name:'Helvetica Neue',size:10,color:'#202020'};
  range.format.verticalAlignment='center'; range.format.rowHeight=14;
  sheet.getRange(`A1:${end}1`).format.rowHeight=15;
  sheet.getRange(`A1:A${rows}`).format.columnWidth=2.83203125;
  cell(sheet,'B2',title);cell(sheet,'B3',sheet.name);
  sheet.getRange(`B2:${end}2`).format.borders={bottom:{style:'thin',color:'#B6C8D4'}};
  sheet.getRange(`B2:${end}2`).format.rowHeight=23; sheet.getRange('B2').format.font={name:'Helvetica Neue',size:14,color:'#233B50',bold:true};
  cell(sheet,'A2','x');sheet.getRange('A2').format.font={color:'#B7B7B7',size:10,name:'Helvetica Neue'};
  cell(sheet,'A5','x');sheet.getRange('A5').format.font={color:'#B7B7B7',size:10,name:'Helvetica Neue'};
}
function header(sheet,range) {
  sheet.getRange(range).format.fill='#F2F2F2'; sheet.getRange(range).format.font={name:'Helvetica Neue',size:10,bold:true,color:'#202020'};
  sheet.getRange(range).format.horizontalAlignment='center';sheet.getRange(range).format.wrapText=true;
}
function formulaSummary(sheet,statusColumn,n) {
  sheet.getRange('B5:H5').values=[['Total','PASS','FAIL','BLOCKED','NOT EXECUTED','Keberhasilan','Cakupan']];header(sheet,'B5:H5');
  formula(sheet,'B6',`=COUNTA(B9:B${8+n})`);
  for (const [address,status] of [['C6','PASS'],['D6','FAIL'],['E6','BLOCKED'],['F6','NOT EXECUTED']])
    formula(sheet,address,`=COUNTIFS(${statusColumn}9:${statusColumn}${8+n},"${status}")`);
  formula(sheet,'G6','=IFERROR(C6/SUM(C6:D6),"n.a.")');formula(sheet,'H6','=IFERROR(SUM(C6:D6)/B6,"n.a.")');
  sheet.getRange('B6:H6').format.horizontalAlignment='right';sheet.getRange('G6:H6').setNumberFormat('0.00%');
}

for (const mode of ['cases','recap']) {
  const wb=Workbook.create();
  for (const name of ['Rekap',...keys,'KNF06']) wb.worksheets.add(name);
  const isCases=mode==='cases'; const end=isCases?'M':'H';
  for (const key of keys) {
    const sheet=wb.worksheets.getItem(key);const rows=cases.filter(c=>c.requirement===key);const n=rows.length;
    setup(sheet,`Hasil pengujian ${key.replace('KNF','KNF-')}`,end,n+9);
    const fields=isCases?['id','requirement','name','purpose','precondition','test_data','steps','expected','actual','status','evidence','notes']:
      ['id','name','actual','status','duration_s','evidence','notes'];
    const headings=isCases?['Test Case ID','Requirement ID','Nama pengujian','Tujuan','Precondition','Test data','Test steps','Expected result','Actual result','Status','Evidence','Catatan']:
      ['Test Case ID','Nama pengujian','Actual result','Status','Durasi (detik)','Evidence','Catatan'];
    sheet.getRange(`B8:${end}8`).values=[headings];header(sheet,`B8:${end}8`);
    cell(sheet,'A8','x');sheet.getRange('A8').format.font={color:'#B7B7B7',size:10,name:'Helvetica Neue'};
    sheet.getRange(`B9:${end}${n+8}`).values=rows.map(r=>fields.map(k=>r[k]??''));
    const widths=isCases?[24,16,44,36,58,46,78,65,100,18,90,65]:[24,46,105,18,18,95,75];
    for(let i=0;i<widths.length;i++)sheet.getRangeByIndexes(0,i+1,n+9,1).format.columnWidth=widths[i];
    sheet.getRange(`B8:${end}${n+8}`).format.wrapText=true;
    // Fit only actual multi-line rows at the chosen widths; no compressed narrative.
    sheet.getRange(`B8:${end}8`).format.rowHeight=28;
    rows.forEach((row,index)=>{
      let lines=1;fields.forEach((k,j)=>{
        const value=String(row[k]??'');const chars=Math.max(8,Math.floor(widths[j]*0.91));
        lines=Math.max(lines,value.split('\n').reduce((sum,part)=>sum+(Math.ceil(part.length/chars)||1),0));
      });
      sheet.getRange(`B${index+9}:${end}${index+9}`).format.rowHeight=lines===1?14:14*Math.min(28,lines)+3;
    });
    sheet.freezePanes.freezeRows(8);sheet.freezePanes.freezeColumns(isCases?4:3);
    const status=isCases?'K':'E';formulaSummary(sheet,status,n);
    const range=sheet.getRange(`${status}9:${status}${n+8}`);
    range.dataValidation={rule:{type:'list',values:['PASS','FAIL','BLOCKED','NOT EXECUTED']}};
    range.conditionalFormats.add('containsText',{text:'FAIL',format:{fill:'#FCE8E6',font:{color:'#9C241B',bold:true}}});
    range.conditionalFormats.add('containsText',{text:'BLOCKED',format:{fill:'#FFF2CC',font:{color:'#7F6000'}}});
    if(!isCases)sheet.getRange(`F9:F${n+8}`).setNumberFormat('0.000');
  }
  const sum=wb.worksheets.getItem('Rekap');setup(sum,'Rekap pengujian nonfungsional','I',17);
  const widths=[17,12,12,12,12,20,18,18];
  widths.forEach((width,i)=>sum.getRangeByIndexes(0,i+1,17,1).format.columnWidth=width);
  sum.getRange('B5:I5').values=[['Kebutuhan','Total','PASS','FAIL','BLOCKED','NOT EXECUTED','Keberhasilan','Cakupan']];header(sum,'B5:I5');sum.getRange('B5:I5').format.rowHeight=28;
  keys.forEach((key,index)=>{
    const row=index+6;cell(sum,`B${row}`,key.replace('KNF','KNF-'));
    sum.getRange(`C${row}:I${row}`).formulas=[['B','C','D','E','F','G','H'].map(col=>`='${key}'!${col}6`)];
  });
  cell(sum,'B10','Total'); for(const col of ['C','D','E','F','G'])formula(sum,`${col}10`,`=SUM(${col}6:${col}9)`);
  formula(sum,'H10','=IFERROR(D10/SUM(D10:E10),"n.a.")');formula(sum,'I10','=IFERROR(SUM(D10:E10)/C10,"n.a.")');
  sum.getRange('B10:I10').format.font={name:'Helvetica Neue',size:10,bold:true};sum.getRange('B10:I10').format.borders={top:{style:'thin',color:'#A5A5A5'}};
  sum.getRange('C6:I10').format.horizontalAlignment='right';sum.getRange('H6:I10').setNumberFormat('0.00%');
  cell(sum,'B12','KNF-06');cell(sum,'C12','NOT EXECUTED');cell(sum,'E12','Di luar perhitungan. Aplikasi belum di-hosting.');
  cell(sum,'B14','Tanggal');cell(sum,'D14',summary.generated_wib);
  cell(sum,'B15','Keberhasilan = PASS / (PASS + FAIL).');
  cell(sum,'B16','Cakupan = (PASS + FAIL) / seluruh kasus KNF-02/04/07/08.');
  cell(sum,'B17','Sumber: case-results.json, backend-junit.xml, dan log Playwright final.');
  const hosting=wb.worksheets.getItem('KNF06');setup(hosting,'Penundaan pengujian hosting','E',9);
  [18,22,75,24].forEach((w,i)=>hosting.getRangeByIndexes(0,i+1,9,1).format.columnWidth=w);
  hosting.getRange('B5:E5').values=[['Requirement','Status','Alasan','Dalam denominator']];header(hosting,'B5:E5');
  hosting.getRange('B6:E6').values=[['KNF-06','NOT EXECUTED','Aplikasi berjalan pada localhost dan belum di-deploy. Tidak ada pengujian hosting.', 'Tidak']];
  hosting.getRange('B5:E6').format.wrapText=true;hosting.getRange('B6:E6').format.rowHeight=42;
  wb.recalculate();
  const headline=sum.getRange('C10:I10').values[0];
  if(headline[0]!==cases.length || headline[1]!==summary.counts.PASS || headline[2]!==summary.counts.FAIL)throw new Error('Summary reconciliation failed '+JSON.stringify(headline));
  // Verify formulas react to a changed test outcome, then restore the real evidence.
  const sample=wb.worksheets.getItem('KNF08');const statusAddress=isCases?'K9':'E9';const prior=sample.getRange(statusAddress).values[0][0];
  cell(sample,statusAddress,'FAIL');wb.recalculate();const changed=sum.getRange('D10:E10').values[0];
  if(changed[0]!==summary.counts.PASS-1 || changed[1]!==summary.counts.FAIL+1)throw new Error('Recalculation boundary failed');
  cell(sample,statusAddress,prior);wb.recalculate();
  checks.push({workbook:mode,summary:sum.getRange('B6:I10').values,recalculation_change_and_restore:true});
  const fileName=isCases?'Test_Cases.xlsx':'Rekap_Hasil_Pengujian.xlsx';
  await (await SpreadsheetFile.exportXlsx(wb)).save(path.join(output,fileName));
  console.log(`Exported ${fileName}`);
  for(const key of ['Rekap',...keys,'KNF06']) {
    const range=key==='Rekap'?'A1:I17':key==='KNF06'?'A1:E7':(isCases?'A1:F12':'A1:E12');
    const png=await wb.render({sheetName:key,range,scale:1,format:'png'});
    await fs.writeFile(path.join(previewDir,`${mode}-${key}.png`),new Uint8Array(await png.arrayBuffer()));
  }
  const errors=await wb.inspect({kind:'match',searchTerm:'#REF!|#DIV/0!|#VALUE!|#NAME\\?|#N/A|#NUM!|#NULL!',options:{useRegex:true,maxResults:20},maxChars:2000});
  checks.push({workbook:mode,error_scan:errors.ndjson});
}
await fs.writeFile(path.join(output,'workbook_validation.json'),JSON.stringify(checks,null,2));
