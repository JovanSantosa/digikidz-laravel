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
 ["Bintang jatuh","Falling star","Perulangan","Sedang","star","Saat bendera hijau diklik, bintang harus jatuh 3 kali. Tiap kali jatuh, nilai y berkurang 6.","When the green flag is clicked, make the star fall three times. Each fall lowers y by 6.","bendera",[repeat(2),change("y",-6),end]],
 ["Nyawa pesawat","Spaceship lives","Kondisi","Sedang","heart","Setiap kali spasi ditekan (pesawat tertabrak musuh), kurangi energi 1 hanya jika energi masih lebih dari 0. Energi tidak boleh turun di bawah 0.","Each time you press space (an enemy hits the spaceship), subtract 1 from energy (energi) only if it is still above 0. Energy must not drop below 0.","spasi",[cond("energi","<",0),change("energi",-1),end]],
 ["Berlian Nano","Nano’s diamond","Variabel","Sedang","gem","Saat spasi ditekan (Nano menyentuh berlian), tambah skor 1 lalu pindahkan berlian ke x = 170 supaya muncul lagi di kanan.","When you press space (Nano touches the diamond), add 1 to the score (skor), then move the diamond to x = 170 so it appears again on the right.","spasi",[change("energi",1),set("x",170)]],
 ["Dinding labirin","Maze wall","Kondisi","Sulit","flag","Setiap kali spasi ditekan (pemain menyentuh dinding), jika x lebih dari 5, kurangi energi 1 lalu kembalikan pemain ke posisi awal x = -150. Jika x 5 atau kurang, semuanya tetap.","Each time you press space (the player touches a wall), if x is greater than 5, subtract 1 from energy (energi) and send the player back to the start at x = -150. If x is 5 or less, change nothing.","spasi",[cond("x",">",5),set("energi",-1),set("x",-150),end]],
 ["Balon beruntun","Balloon streak","Perulangan","Sulit","bolt","Saat spasi ditekan, pecahkan 3 balon merah. Tiap balon menambah skor 2 dan menaikkan y sebesar 4.","When you press space, pop 3 red balloons. Each balloon adds 2 to the score (skor) and raises y by 4.","spasi",[repeat(3),change("skor",1),change("y",4),end]],
 ["Game over","Game over","Kondisi","Sulit","bug","Setiap kali spasi ditekan (monster menyentuh pemain), kurangi energi 1. Jika energi menjadi tepat 0, skor kembali ke 0 (game over). Jika tidak, skor tetap.","Each time you press space (the monster touches the player), subtract 1 from energy (energi). If energy becomes exactly 0, set the score (skor) back to 0 (game over). Otherwise the score stays.","spasi",[change("energi",-1),cond("energi",">",0),set("skor",0),end]],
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
