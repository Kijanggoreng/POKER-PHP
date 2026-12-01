const vm=require('vm'),fs=require('fs'),path=require('path');
const JS=path.join(__dirname,'..','..','public','js');
// UI smoke test: runs the real front-end scripts against a stub DOM and scripted server events.
const errors=[];
function mkEl(tag='div'){
  const cache={};
  const base={tag,style:{setProperty(){}},dataset:{},children:[],_html:'',textContent:'',value:'',checked:false,hidden:false,disabled:false,offsetWidth:0,clientWidth:800,clientHeight:600,type:'',options:[{}],scrollTop:0,scrollHeight:0,
   classList:null,className:'',
   getBoundingClientRect(){return{left:100,top:100,width:50,height:70,right:150,bottom:170}},
   animate(){return{finished:Promise.resolve()}},
   addEventListener(){},removeEventListener(){},setAttribute(){},getAttribute(){return null},focus(){},click(){},
   append(...c){this.children.push(...c)},appendChild(c){this.children.push(c);return c},remove(){},
   querySelector(sel){return cache[sel]||(cache[sel]=mkEl())},
   querySelectorAll(sel){return cache['*'+sel]||(cache['*'+sel]=[mkEl(),mkEl()])},
   closest(){return null},contains(){return false},replaceWith(){},scrollIntoView(){},setPointerCapture(){},tabIndex:0};
  const cl=new Set();
  base.classList={add:(...a)=>a.forEach(x=>cl.add(x)),remove:(...a)=>a.forEach(x=>cl.delete(x)),toggle:(x,f)=>{(f===undefined?!cl.has(x):f)?cl.add(x):cl.delete(x)},contains:x=>cl.has(x)};
  Object.defineProperty(base,'innerHTML',{get(){return this._html},set(v){this._html=String(v)}});
  return base;
}
const sels={};
const doc={querySelector(s){return sels[s]||(sels[s]=mkEl())},querySelectorAll(s){return sels['*'+s]||(sels['*'+s]=[mkEl(),mkEl(),mkEl()])},createElement:mkEl,addEventListener(){},body:mkEl('body'),documentElement:mkEl()};
const store={};
let fetchLog=[];
const mkPlayers=(over)=>[
 {seat:0,key:'',name:'You',title:'Player',avatar:'😎',color:'#d4af37',style:'',desc:'',human:true,level:5,chips:1000,bet:0,folded:false,allIn:false,out:false,act:'',hole:[12,25],inHand:true,stat:{hands:3,vpip:.3,pfr:.1,af:1}},
 {seat:1,key:'rock',name:'Marcus',title:'The Rock',avatar:'🗿',color:'#777',style:'Tight',desc:'x',human:false,level:5,chips:1000,bet:0,folded:false,allIn:false,out:false,act:'',hole:null,inHand:true,stat:{hands:3,vpip:.3,pfr:.1,af:1}},
 {seat:2,key:'bluffer',name:'Lola',title:'The Bluffer',avatar:'🎭',color:'#a5a',style:'Dec',desc:'y',human:false,level:5,chips:1000,bet:0,folded:false,allIn:false,out:false,act:'',hole:null,inHand:true,stat:{hands:3,vpip:.3,pfr:.1,af:1}}].map((p,i)=>Object.assign(p,(over||{})[i]||{}));
const snap=(o={})=>Object.assign({chips:[990,1000,995],bets:[10,0,5],folded:[false,false,false],allIn:[false,false,false],out:[false,false,false],acts:['','','SB 5'],pot:0,dealer:0,turn:-1},o);
const state=(o={})=>Object.assign({handNo:1,street:0,board:[],pot:15,dealer:0,sbSeat:1,bbSeat:2,toAct:0,handOver:false,gameOver:false,sb:5,bb:10,level:5,players:mkPlayers(),legal:{canFold:true,canCheck:false,toCall:10,call:10,canRaise:true,raiseMin:20,raiseMax:1000,isBet:false},currentBet:10,results:{},bets:15,blindEvery:5,blindIdx:0,handsToBlindUp:4,coachOn:true,coach:{hand:{pre:{hi:14,lo:13,suited:true}},cat:0,equity:61,need:25,tier:'premium',draw:'flush',outs:9,tip:'good',tp:{eq:61,need:25},nOpp:2},placement:1,total:3},o);
const events1=[{t:'hand',handNo:1,dealer:0,sb:1,bb:2,sbAmt:5,bbAmt:10,blindUp:true,order:[1,2,0],hole:[12,25],snap:snap({bets:[0,0,0],acts:['','',''],chips:[1000,1000,1000]})},
 {t:'blind',seat:1,label:'SB 5',snap:snap()},{t:'blind',seat:2,label:'BB 10',snap:snap()},
 {t:'action',seat:1,type:'raise',label:'RAISE 30',mood:'nervous',allIn:false,snap:snap({bets:[0,30,10],acts:['','RAISE 30','BB 10']})},
 {t:'action',seat:2,type:'fold',label:'FOLD',mood:'neutral',allIn:false,snap:snap({folded:[false,false,true],acts:['','RAISE 30','FOLD']})}];
const events2=[{t:'action',seat:0,type:'call',label:'CALL 30',allIn:false,snap:snap()},
 {t:'street',street:1,cards:[0,1,2],snap:snap({bets:[0,0,0],pot:70})},
 {t:'action',seat:1,type:'raise',label:'ALL-IN 970',mood:'confident',allIn:true,snap:snap()},
 {t:'action',seat:0,type:'call',label:'ALL-IN 970',allIn:true,snap:snap()},
 {t:'street',street:2,cards:[20],snap:snap()},{t:'street',street:3,cards:[30],snap:snap()},
 {t:'showdown',reveal:{0:[12,25],1:[5,6]},hands:{0:1,1:0},descs:{0:{c:1,k:[13,0]},1:{c:0,k:[14,0]}},best:{0:[12,25,0,1,2],1:[5,6,20,30,1]},snap:snap()},
 {t:'award',pots:[{amount:2000,winners:[0],hand:1,desc:{c:1,k:[13,0]}}],gains:[2000,0,0],net:[1000,-1000,0],byFold:false,review:[{kind:'good',key:'good',p:{n:'Marcus',m:{c:1,k:[13,0]},t:{c:2,k:[9,4]}}},{kind:'bluff',key:'bluff',p:{n:'Lola',m:{c:0,k:[14,0]},t:{c:1,k:[10,0]}}},{kind:'info',key:'free',p:{}}],gameOver:true,snap:snap({chips:[2000,0,1000],pot:0,bets:[0,0,0],out:[false,true,false]})}];
const ctx={console,setTimeout,clearTimeout,setInterval,clearInterval,Promise,Math,JSON,Set,Object,Array,Number,String,Date,performance:{now:()=>Date.now()},
 requestAnimationFrame:f=>setTimeout(()=>f(Date.now()),1),navigator:{languages:['id-ID']},innerHeight:800,innerWidth:400,
 localStorage:{getItem:k=>k in store?store[k]:null,setItem:(k,v)=>{store[k]=v}},
 window:null,document:doc,addEventListener(){},
 fetch:async(url,opt)=>{const n=url.split('api=')[1];fetchLog.push(n);let body={};
   if(n==='state')body={state:null,events:[]};
   if(n==='new')body={state:state(),events:events1};
   if(n==='action')body={state:state({handOver:true,gameOver:true,toAct:-1,legal:null,coach:null,players:mkPlayers([{chips:2000},{chips:0,out:true},{chips:1000}])}),events:events2};
   if(n==='next')body={state:state(),events:events1};
   if(n==='coach')body={state:state(),events:[]};
   return{ok:true,json:async()=>body}},
 SpeechSynthesisUtterance:function(){},AudioContext:undefined};
ctx.window=ctx;ctx.POKER_BOOT={version:'1.0.0',avatars:['😎','🤠','🦁','🐯','🐼','🦄','🐲','👑'],start:1000,stakes:[{id:'a',name:'Micro',sb:5,bb:10,blurb:'b'},{id:'b',name:'Low',sb:10,bb:20,blurb:'c'}],
 profiles:['rock','aggressor','bluffer','math','station','adaptive','maniac','shark','fox','hothead','rookie','professor','iceman','nana'].map(k=>({key:k,name:k,title:'T',avatar:'🗿',color:'#fff',style:'s',desc:'d',pitch:1,rate:1}))};
vm.createContext(ctx);
for(const f of ['i18n','lang-en','lang-id','lang-more','audio','lines','kit','art','game','ui']){try{vm.runInContext(fs.readFileSync(path.join(JS,f+'.js'),'utf8'),ctx,{filename:f+'.js'})}catch(e){console.log('LOAD ERROR',f,e.stack.split('\n').slice(0,3).join(' | '));process.exit(1)}}
const run=s=>vm.runInContext(s,ctx);
(async()=>{
  try{
    // i18n coverage: every language must provide the keys Spanish (the reference "core" pack) provides, with matching placeholders
    const en=run('I18N.en'),core=Object.keys(run('I18N.es'));let bad=0;
    for(const l of ['id','es','pt','fr','de','ru','ja','zh','ar']){const pack=run('I18N.'+l);
      for(const k of core){ if(pack[k]===undefined){console.log('MISSING',l,k);bad++;continue}
        const ph=v=>typeof v==='string'?(v.match(/\{\w+\}/g)||[]).sort().join():JSON.stringify(Array.isArray(v)?v.length:Object.keys(v).length);
        if(en[k]!==undefined&&ph(en[k])!==ph(pack[k])&&!['hand','rankN'].includes(k)){console.log('PLACEHOLDER',l,k,ph(en[k]),'vs',ph(pack[k]));bad++} } }
    console.log('i18n issues:',bad);
    for(const l of ['en','id','es','pt','fr','de','ru','ja','zh','ar']) run('changeLang("'+l+'",true)');
    run('changeLang("id",true)');
    run('settings.speed=100; settings.chat=true;');
    run('buildSlots(); setCount(8); setCount(3); ["random","clones","sharks","fish","chaos"].forEach(slotPreset); setLevel(9);');
    await run('startGame()');
    console.log('after startGame: busy=',run('busy'),'G.handNo=',run('G.handNo'));
    await run('act("call")');
    console.log('after act: gameOver=',run('G.gameOver'),'stats.hands=',run('stats.hands'),'ach=',run('[...achDone].join(",")'));
    // UI paths
    run('settingsModal(null,0); settingsModal(null,1); settingsModal(null,2); settingsModal(null,3); howtoModal(); oppsModal(); aboutModal(); statsModal(); guideModal(0); guideModal(1); guideModal(2); guideModal(3); profileModal(1); profileModal(0); logModal(); pauseModal(); sendEmote("😎"); startTour(); confirmModal("x",()=>{},null); changeAvatar("🦁");');
    run('G=Object.assign({},G,{handOver:false,gameOver:false,toAct:0,legal:{canFold:true,canCheck:false,toCall:10,call:10,canRaise:true,raiseMin:20,raiseMax:1000,isBet:false},coach:{hand:{d:{c:2,k:[9,4]}},cat:2,equity:50,need:20,tier:null,draw:"oesd",outs:8,tip:"bad",tp:{eq:50,need:20},nOpp:1}}); renderControls(); renderRaisePanel(); premove="any"; renderControls(); premove="cf"; renderControls(); premove="cw"; renderControls(); renderWait();');
    await new Promise(r=>setTimeout(r,200));
    run('lastHandEvents=curEvents.slice()');
    await run('replayLast()');
    await run('nextHand()');
    run('syncFull(G); layoutSeats(); seatXY(3,9); showReview([{kind:"info",key:"free",p:{}}]); flash("X"); confetti(5,true); shake(); emo(1,"x"); say(1,"hi"); thinkDots(1); hideSay(1); botReact("greet"); botReact("humanAllIn"); floatText(1,"+1","#fff"); sparks(1);');
    console.log('pickLine samples:',run('[pickLine("rock","think","nervous"),pickLine("zzz","raise","confident"),pickLine("fox","win","neutral")].join(" | ")'));
    console.log('fetch calls:',fetchLog.join(','));
    console.log('UI SMOKE OK');
  }catch(e){console.log('SMOKE ERROR:',e.stack.split('\n').slice(0,6).join('\n'));process.exit(1)}
  process.exit(0);
})();
process.on('unhandledRejection',e=>{console.log('UNHANDLED',e&&e.stack?e.stack.split('\n').slice(0,4).join(' | '):e);process.exit(1)});
