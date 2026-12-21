const change = (axis, n) => ({kind:"change", value:axis, n});
const set = (axis,n) => ({kind:"set",value:axis,n});
const repeat = n => ({kind:"repeat",n});
const cond = (axis,op,n) => ({kind:"if",value:axis,op,n});
const end = {kind:"end"};
const rows = [
 ["Gerakan Robot","Robot Movement","Gerakan","Mudah","robot","Setiap kali panah kanan ditekan, robot harus bergeser 10 langkah ke kanan. Tingginya tetap.","Each time you press the right arrow, move the robot 10 steps right. Keep its height the same.","kanan",[change("x",-10)]],
 ["Menambah Skor","Adding Points","Variabel","Mudah","coin","Setiap kali spasi ditekan untuk mengambil koin, tambah skor sebanyak 5. Koin berikutnya harus menambah skor lagi.","Each time you press space to collect a coin, add 5 to the score (skor). Each new coin should increase the score again.","spasi",[set("skor",5)]],
 ["Gerakan Roket","Rocket Movement","Gerakan","Mudah","rocket","Setiap kali panah atas ditekan, roket harus naik 20 langkah tanpa bergeser ke samping.","Each time you press the up arrow, move the rocket up 20 steps without moving sideways.","atas",[change("x",20)]],
 ["Posisi Awal","Starting Position","Koordinat","Mudah","portal","Saat bendera hijau diklik, pindahkan portal ke koordinat x = 30 dan y = 20, dari posisi awal mana pun.","When the green flag is clicked, move the portal to x = 30 and y = 20 from any starting position.","bendera",[set("x",30),set("x",20)]],
 ["Skor dan Waktu Awal","Starting Score and Timer","Variabel","Mudah","flag","Saat bendera hijau diklik, permainan dimulai dengan skor 0 dan waktu 30. Atur kedua nilai itu, apa pun nilai sebelumnya.","When the green flag is clicked, the game starts with score (skor) 0 and timer (waktu) 30. Set both values, whatever they were before.","bendera",[set("skor",0),set("waktu",3)]],
 ["Mengumpulkan Koin","Collecting Coins","Perulangan","Sedang","coin","Karakter bisa digerakkan dengan tombol panah. Setiap kali karakter menyentuh koin: koin harus menghilang, skor bertambah 10, lalu koin muncul lagi di posisi acak.","The character moves with the arrow keys. Every time the character touches a coin: the coin must disappear, the score (skor) goes up by 10, and the coin reappears at a random position.","spasi",[repeat(2),change("skor",10),end]],
 ["Hitung Mundur","Countdown Timer","Kondisi","Sedang","bolt","Saat game dimulai (bendera hijau diklik), waktu berkurang 1 setiap detik. Saat waktu mencapai 0, hitungan harus berhenti dan waktu tidak boleh kurang dari 0.","When the game starts (green flag clicked), the timer (waktu) goes down by 1 every second. When it reaches 0 it must stop and never go below 0.","spasi",[cond("waktu","<",0),change("waktu",-1),end]],
 ["Ekspresi Karakter","Character Expressions","Kondisi","Sedang","bug","Kirby bisa digerakkan dengan tombol panah. Buat skrip agar saat Kirby menyentuh pedang kostumnya menjadi Sword Kirby (memegang pedang), dan saat menyentuh palu kostumnya menjadi Hammer Kirby (memegang palu).","Kirby moves with the arrow keys. Build the script so that touching the sword changes the costume to Sword Kirby (sword in hand) and touching the hammer changes it to Hammer Kirby (hammer in hand).","spasi",[cond("skor",">",9),change("kostum",2),end]],
 ["Berganti Latar","Changing Backdrops","Variabel","Mudah","star","Latar berganti sesuai kondisi, tetapi urutannya tertukar. Perbaiki agar: game dibuka → START, game dimulai (tombol Mulai diklik) → ARENA, waktu habis → GAME OVER, skor mencapai 5 → GAME WIN. Skor didapat dengan mengumpulkan koin memakai karakter.","The backdrops are mixed up. Fix them so: game opened → START, game started (Start button clicked) → ARENA, time runs out → GAME OVER, score reaches 5 → GAME WIN. You earn score by collecting coins with the character.","spasi",[set("latar",3),set("kostum",1)]],
 ["Naik Level","Level Up","Kondisi","Sulit","gem","Karakter bisa digerakkan dengan tombol panah. Saat karakter mengumpulkan 5 berlian, game naik ke tahap berikutnya: pintu terbuka (kostum Terbuka) dan penjaga menghilang. Sebelum 5 berlian, pintu tetap tertutup.","The character moves with the arrow keys. When the character collects 5 diamonds the game moves on: the door opens (costume Terbuka) and the guard disappears. Before 5 diamonds the door stays closed.","spasi",[cond("skor",">",9),change("level",1),change("skor",0),end]]
];
export const missions = rows.map(([title,titleEn,topic,level,art,goal,goalEn,event,blocks],i)=>({id:i,title,titleEn,topic,level,art,goal,goalEn,event,blocks}));
export const practice = {id:-1,title:"Pemanasan robot",titleEn:"Robot warm-up",topic:"Gerakan",level:"Latihan",art:"robot",goal:"Klik bendera hijau agar robot maju 15 langkah ke kanan. Perbaiki angka pada blok lalu jalankan kembali.",goalEn:"Click the green flag to move the robot 15 steps to the right. Fix the number in the block and run it again.",event:"bendera",blocks:[change("x",-15)]};
export const axes=["x","y","skor","energi","ukuran","waktu","level","kostum","latar"];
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
export const initial={x:0,y:0,skor:0,energi:3,ukuran:100,waktu:0,level:1,kostum:1,latar:1};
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
