import { missions, fresh, valid, initial, simulate } from "./missions.mjs";
const fixes=[
 {i:0,n:10},{i:0,mode:"change"},{i:0,value:"y"},{i:1,value:"y"},{i:1,mode:"set"},
 {i:0,n:3},{i:0,op:">"},{i:1,mode:"set"},{i:0,n:2},{i:2,mode:"set"}
];
export function solution(id){
 const ref=fresh(missions[id]),{i,...patch}=fixes[id]; Object.assign(ref.blocks[i],patch);
 return ref;
}
export function pass(id,p){
 const m=missions[id]; if(!valid(m,p))return false;
 const ref=solution(id);
 for(const offset of [-8,0,1,4,5,9,10,13]){
  let a={...initial,x:offset,y:-offset,skor:offset,energi:offset,ukuran:97,waktu:offset,level:offset,kostum:offset,latar:offset},b={...a};
  for(const ev of ["kanan","atas","spasi","bendera",m.event,m.event]){
   const r=simulate(ref,a,ev),s=simulate(p,b,ev);
   if(s.truncated)return false;
   if(JSON.stringify(r.state)!==JSON.stringify(s.state))return false;
   if([5].includes(id)&&JSON.stringify(r.history)!==JSON.stringify(s.history))return false;
   a=r.state;b=s.state;
  }
 }
 return true;
}
