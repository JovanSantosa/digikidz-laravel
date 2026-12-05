const change = (axis, n) => ({kind:"change", value:axis, n});
const set = (axis,n) => ({kind:"set",value:axis,n});
const repeat = n => ({kind:"repeat",n});
const cond = (axis,op,n) => ({kind:"if",value:axis,op,n});
const end = {kind:"end"};
const rows = [
 ["Robot tersesat","Lost robot","Gerakan","Mudah","robot","Setiap kali panah kanan ditekan, robot harus bergeser 10 langkah ke kanan. Tingginya tetap.","Each time you press the right arrow, move the robot 10 steps right. Keep its height the same.","kanan",[change("x",-10)]],
 ["Koin kosmik","Cosmic coin","Variabel","Mudah","coin","Setiap kali spasi ditekan untuk mengambil koin, tambah skor sebanyak 5. Koin berikutnya harus menambah skor lagi.","Each time you press space to collect a coin, add 5 to the score (skor). Each new coin should increase the score again.","spasi",[set("skor",5)]],
 ["Roket meluncur","Rocket launch","Gerakan","Mudah","rocket","Setiap kali panah atas ditekan, roket harus naik 20 langkah tanpa bergeser ke samping.","Each time you press the up arrow, move the rocket up 20 steps without moving sideways.","atas",[change("x",20)]],
 ["Portal bintang","Star portal","Koordinat","Mudah","portal","Saat bendera hijau diklik, pindahkan portal ke koordinat x = 30 dan y = 20, dari posisi awal mana pun.","When the green flag is clicked, move the portal to x = 30 and y = 20 from any starting position.","bendera",[set("x",30),set("x",20)]],
 ["Kristal raksasa","Giant crystal","Tampilan","Sedang","gem","Saat bendera hijau diklik, atur ukuran kristal menjadi 100%, lalu perbesar 10 poin persentase sebanyak 3 kali hingga 130%.","When the green flag is clicked, set the crystal’s size to 100%, then increase it by 10 percentage points three times to reach 130%.","bendera",[set("ukuran",100),repeat(2),change("ukuran",10),end]],
 ["Orbit bintang","Star orbit","Perulangan","Sedang","star","Saat spasi ditekan, bintang harus bergerak 4 kali. Tiap langkah menambah x sebesar 5 dan y sebesar 2.","When you press space, move the star four times. Each step adds 5 to x and 2 to y.","spasi",[repeat(4),change("x",5),change("y",-2),end]],
 ["Bug penjaga","Gatekeeper bug","Kondisi","Sedang","bug","Setiap kali spasi ditekan, tambah skor 3 hanya jika posisi x lebih besar dari 0. Di tengah atau di kiri, skor tetap.","Each time you press space, add 3 to the score (skor) only if x is greater than 0. At the center or to the left, keep the score the same.","spasi",[cond("x","<",0),change("skor",3),end]],
 ["Energi ekstra","Extra energy","Kondisi","Sulit","heart","Setiap kali spasi ditekan, tambah energi 1 hanya jika energi kurang dari 5. Energi penuh harus tetap 5.","Each time you press space, add 1 to energy (energi) only if it is below 5. Full energy must stay at 5.","spasi",[cond("energi",">",5),change("energi",1),end]],
 ["Kilatan ganda","Double flash","Perulangan","Sulit","bolt","Saat panah kanan ditekan, lakukan 2 langkah. Di tiap langkah, geser 10 ke kanan dan tambah skor 1.","When you press the right arrow, take two steps. At each step, move 10 to the right and add 1 to the score (skor).","kanan",[repeat(2),change("x",10),change("skor",-1),end]],
 ["Gerbang akhir","Final gate","Kondisi","Sulit","flag","Saat spasi ditekan, jika skor lebih dari 9, pindahkan bendera ke x = 40 dan tambah energi 2. Jika skor 9 atau kurang, semuanya tetap.","When you press space, if the score (skor) is greater than 9, move the flag to x = 40 and add 2 to energy (energi). If the score is 9 or less, change nothing.","spasi",[cond("skor",">",10),set("x",40),change("energi",2),end]],
];
export const missions = rows.map(([title,titleEn,topic,level,art,goal,goalEn,event,blocks],i)=>({id:i,title,titleEn,topic,level,art,goal,goalEn,event,blocks}));
export const practice = {id:-1,title:"Pemanasan robot",titleEn:"Robot warm-up",topic:"Gerakan",level:"Latihan",art:"robot",goal:"Klik bendera hijau agar robot maju 15 langkah ke kanan. Perbaiki angka pada blok lalu jalankan kembali.",goalEn:"Click the green flag to move the robot 15 steps to the right. Fix the number in the block and run it again.",event:"bendera",blocks:[change("x",-15)]};
export const axes=["x","y","skor","energi","ukuran"];
export function fresh(m){return {event:m.event,blocks:m.blocks.map(b=>({...b}))};}
export function valid(_mission, program){
 if(!program || !["kanan","spasi","atas","bendera"].includes(program.event) || !Array.isArray(program.blocks) || program.blocks.length>80)return false;
 let depth=0;
 for(const b of program.blocks){
  if(!b || typeof b!=="object")return false;
  if(b.kind==="end"){if(--depth<0)return false;continue;}
  if(!Number.isInteger(b.n)||Math.abs(b.n)>180)return false;
  if(b.kind==="repeat"){
   if(b.n<0||b.n>12)return false;
  }else{
   if(!axes.includes(b.value))return false;
   if(b.kind==="if"){if(!["<","=",">"].includes(b.op))return false;}
   else if(!["set","change"].includes(b.kind)||!["set","change"].includes(b.mode??b.kind))return false;
  }
  if((b.kind==="repeat"||b.kind==="if")&&++depth>10)return false;
 }
 return depth===0;
}
export const initial={x:0,y:0,skor:0,energi:3,ukuran:100};
export function simulate(p,state,event){
 const history=[],s={...state};
 let steps=0,truncated=false;
 function apply(from,to){
  for(let i=from;i<to;i++){
   if(++steps>512){truncated=true;return;}
   const b=p.blocks[i];
   if(b.kind==="repeat"||b.kind==="if"){
    let j=i+1,depth=1;
    for(;j<to;j++){let k=p.blocks[j].kind;if(k==="end"&&!--depth)break;if(k==="if"||k==="repeat")depth++;}
    let loops=b.kind==="repeat"?b.n:Number(b.op==="<"?s[b.value]<b.n:b.op===">"?s[b.value]>b.n:s[b.value]===b.n);
    for(let n=0;n<loops&&!truncated;n++)apply(i+1,j);
    i=j;
   }else if(b.kind!=="end"){
    s[b.value]=(b.mode??b.kind)==="set"?b.n:s[b.value]+b.n;
    history.push({...s});
   }
  }
 }
 if(p.event===event)apply(0,p.blocks.length);
 return {state:s,history,truncated};
}
