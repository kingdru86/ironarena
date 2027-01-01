// Runs the original JS rules with a seeded RNG and prints every result as JSON lines.
const path=require('path');const dir=process.argv[2];
require(path.resolve(dir,'items-engine.js'));require(path.resolve(dir,'turn-combat.js'));
const I=globalThis.IroncladItems,C=globalThis.IroncladTurnCombat;
let seed=1;const rnd=()=>{seed=(seed*48271)%2147483647;return seed/2147483647;};
const out=v=>console.log(JSON.stringify(v));
for(let n=0;n<3000;n++){seed=n*7919+13;const slot=Object.keys(I.slots)[n%10];
 out(I.makeItem({id:'i'+n,slot,model:n%3,rarity:n%5,origin:n%4?'found':'crafted',itemLevel:1+n%70},rnd));}
const slots=Object.keys(I.slots);
for(let n=0;n<600;n++){seed=n*104729+7;const cls=I.classIds[n%12],level=1+n%70;let id=0;
 const b={name:'Tester',classId:cls,archetype:cls,chassis:0,head:0,weapon:0,drive:0,attributes:{strength:10,intelligence:10,willpower:10,dexterity:10},combat:{passive:['assault-calibration','reactive-armor','evasion-matrix'][n%3],skill:'shock-burst'},gear:{},progression:{level,rebirth:n%4},inventoryV2:{version:2,items:[],equipped:{}}};
 I.starterKit(b,()=>'s'+(++id));
 for(let k=0;k<6;k++){const slot=slots[Math.floor(rnd()*10)];const it=I.makeItem({id:'x'+k,slot,model:k%3,rarity:1+Math.floor(rnd()*4),origin:'found',itemLevel:level},rnd);delete it.requiredClass;if(slot==='weapon')it.hiddenTrait=Object.keys(I.hiddenWeaponTraits)[n%8];it.enhancement=n%13;it.endowment=k;b.inventoryV2.items.push(it);I.equipItem(b,it.id);}
 let s=C.create(b,{pilot:0,tier:['regular','elite','enhanced','boss','uber','world'][n%6],difficulty:['rookie','veteran','elite'][n%3]},rnd);
 for(let t=0;t<40&&s.status==='active';t++){const r=t%5;const a=r===1?{action:'skill',choice:'class-technique'}:r===3?{action:'skill',choice:['guard','repair-pulse','phase-drive','shock-burst'][t%4]}:{action:'attack'};
  try{C.act(s,a,rnd);}catch(e){C.act(s,{action:'attack'},rnd);}}
 delete s.damageScaleVersion;out({s,seed});}
