import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
const theme=new URL('../wp-content/themes/ukreklamy/',import.meta.url);
const script=name=>readFileSync(new URL(name,theme),'utf8');
function element(extra={}){
  const events=new Map(), attrs=new Map(), classes=new Set();
  return {disabled:false,hidden:false,
    addEventListener(type,fn){events.set(type,fn)},
    removeEventListener(){},
    fire(type,event={}){events.get(type)?.(event)},
    click(){if(!this.disabled)this.fire('click')},
    getAttribute:key=>attrs.get(key),
    setAttribute:(key,value)=>attrs.set(key,value),
    classList:{add:x=>classes.add(x),contains:x=>classes.has(x),toggle(x,on){if(on)classes.add(x);else classes.delete(x)}},
    focus(){}, ...extra};
}
test('more / less works repeatedly and closes extra accordion',()=>{
  let closed=0;
  const trigger=element({click(){closed++;}});
  const items=[element({querySelector:()=>trigger}),element({querySelector:()=>null})];
  const label={innerHTML:'Show +2',textContent:'Show +2'};
  const path=element();path.setAttribute('d','plus');
  const button=element({querySelector:s=>s==='span'?label:path});
  button.setAttribute('aria-expanded','false');
  const section=element({querySelectorAll:()=>items}),wrapper=element({hidden:true});
  const nodes={'services':section,'ukr-services-more':button,'ukr-services-more-wrap':wrapper};
  vm.runInNewContext(script('assets-v1153.js'),{document:{readyState:'complete',getElementById:id=>nodes[id]}});
  assert.equal(wrapper.hidden,false);
  for(let i=0;i<3;i++){
    button.click();assert.equal(button.getAttribute('aria-expanded'),'true');
    assert.ok(items.every(x=>x.classList.contains('is-visible')));
    button.click();assert.equal(button.getAttribute('aria-expanded'),'false');
    assert.ok(items.every(x=>!x.classList.contains('is-visible')));
  }
  assert.equal(closed,3);
  assert.equal(wrapper.hidden,false);
});
test('portfolio arrow advances across unequal widths with centered snap and clamps ends',()=>{
  const sizes=[292,248,360,276,292,248];
  const offsets=sizes.map((_,i)=>sizes.slice(0,i).reduce((a,b)=>a+b+14,0));
  const track=element({scrollLeft:0,clientWidth:800,clientLeft:0,scrollWidth:offsets.at(-1)+sizes.at(-1),
    getBoundingClientRect:()=>({left:0}),
    querySelectorAll(sel){return sel==='img'?[]:cards},
    scrollTo({left}){this.scrollLeft=left;}
  });
  const cards=sizes.map((width,i)=>({getBoundingClientRect:()=>({left:offsets[i]-track.scrollLeft,width})}));
  const prev=element(),next=element(),counter={};
  const nodes={'.worktrack':track,'.ukr-works-prev':prev,'.ukr-works-next':next,'.ukr-works-count':counter};
  const root=element({dataset:{ukrCarousel:'works'},querySelector:s=>nodes[s]});
  const window={matchMedia:()=>({matches:true}),addEventListener(){},removeEventListener(){}};
  vm.runInNewContext(script('assets-v113.js'),{window,document:{querySelector:s=>s.includes('"works"')?root:null,getElementById:()=>null},requestAnimationFrame:()=>1,cancelAnimationFrame(){},setTimeout:()=>1,clearTimeout(){}});
  assert.equal(prev.disabled,true);
  let count=0;
  while(!next.disabled && count++<20){const old=track.scrollLeft;next.click();assert.ok(track.scrollLeft>old);}
  assert.ok(count>=2 && count<20);
  assert.equal(track.scrollLeft,track.scrollWidth-track.clientWidth);
  count=0;
  while(!prev.disabled && count++<20){const old=track.scrollLeft;prev.click();assert.ok(track.scrollLeft<old);}
  assert.ok(count>=2 && count<20);
  assert.equal(track.scrollLeft,0);
});
