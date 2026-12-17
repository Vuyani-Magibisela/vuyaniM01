import './style.css'
import gsap from 'gsap'
import { ScrollTrigger } from 'gsap/ScrollTrigger'
import Lenis from 'lenis'
import { setupProjects } from './projects.js'

gsap.registerPlugin(ScrollTrigger)
const $ = selector => document.querySelector(selector)
const $$ = selector => [...document.querySelectorAll(selector)]
const motion = matchMedia('(prefers-reduced-motion: reduce)')
const reduced = motion.matches
const lifetime = new AbortController()
const loader = $('#loader')
function progress(value){
  $('progress').value = value
  $('#loader span').textContent = value+'%'
}
progress(10)
loader.hidden=false

const menu = $('#menu')
const nav = $('#nav')
const explore = $('#explore')
function toggleMenu(open){
  menu.setAttribute('aria-expanded',String(open))
  nav.classList.toggle('show',open)
  if(open) nav.querySelector('a').focus({preventScroll:true})
}
function closeNavigation(){
  toggleMenu(false)
  explore.setAttribute('aria-expanded','false')
}
explore.onclick = ()=>explore.setAttribute('aria-expanded',String(explore.getAttribute('aria-expanded')!=='true'))
menu.onclick = ()=>toggleMenu(menu.getAttribute('aria-expanded')!=='true')
document.addEventListener('click', e=>{
  if(!menu.contains(e.target) && !explore.contains(e.target))closeNavigation()
})
document.addEventListener('focusin',e=>{
  if(!nav.contains(e.target) && !menu.contains(e.target))closeNavigation()
  else if(!e.target.closest('.explore'))explore.setAttribute('aria-expanded','false')
})
matchMedia('(max-width:760px)').addEventListener('change',closeNavigation)
document.addEventListener('keydown', e=>{
  if(e.key!=='Escape')return
  if(nav.classList.contains('show')){ closeNavigation();menu.focus() }
  else if(explore.getAttribute('aria-expanded')==='true'){ closeNavigation();explore.focus() }
})

// Lenis uses the GSAP clock so there is only one scroll timeline.
const lenis = reduced ? null : new Lenis({lerp:.105, smoothWheel:true})
const tick = seconds => lenis.raf(seconds*1000)
if(lenis) {
  lenis.on('scroll',ScrollTrigger.update)
  gsap.ticker.add(tick)
  gsap.ticker.lagSmoothing(0)
}
function jump(hash, immediate=false) {
  const section = document.getElementById(hash.slice(1))
  if(!section) return
  // The spacer stays in document flow while ScrollTrigger pins the section.
  const top = (section.closest('.pin-spacer')||section).getBoundingClientRect().top+scrollY
  const y = hash==='#stem' ? top : top-$('header').offsetHeight
  if(lenis) lenis.scrollTo(y,{immediate,duration:1.12})
  else window.scrollTo(0,y)
}
$$('a[href^="#"]').forEach(a=>{
  a.addEventListener('click',e=>{
    if(e.metaKey||e.ctrlKey||e.shiftKey||e.altKey) return
    e.preventDefault()
    const hash = a.getAttribute('href')
    if(location.hash!==hash) history.pushState(null,'',hash)
    jump(hash)
    const destination = $(hash)
    destination.tabIndex=-1
    destination.focus({preventScroll:true})
  })
})
window.addEventListener('popstate',()=>jump(location.hash||'#home',true))
if(!reduced && matchMedia('(pointer:fine)').matches){
  $$('.site-pages a').forEach(a=>{
    a.onpointermove=e=>{
      const r=a.getBoundingClientRect()
      gsap.to(a,{x:(e.clientX-r.left-r.width/2)*.2,y:(e.clientY-r.top-r.height/2)*.3,duration:.28,overwrite:true})
    }
    a.onpointerleave=()=>gsap.to(a,{x:0,y:0,duration:.4,ease:'back.out(2)',overwrite:true})
  })
}
setupProjects(lenis,reduced)

// Allow an article to remain readable when its uploaded cover is unavailable.
for (const cover of $$('.story img')) {
  const fallback = () => { cover.src = $('.projects').dataset.images + '/vm.svg' }
  if (cover.complete && !cover.naturalWidth) fallback()
  else cover.addEventListener('error', fallback, {once:true})
}

// Audio is synthesised locally, and starts only on explicit opt-in.
let audio
function tone(frequency, duration=.16) {
  if(!audio || audio.state!=='running') return
  const osc=audio.createOscillator(), gain=audio.createGain(), t=audio.currentTime
  osc.frequency.value=frequency
  gain.gain.setValueAtTime(.0001,t)
  gain.gain.exponentialRampToValueAtTime(.045,t+.015)
  gain.gain.exponentialRampToValueAtTime(.0001,t+duration)
  osc.connect(gain).connect(audio.destination)
  osc.start(t)
  osc.stop(t+duration)
}
const sound=$('#sound')
sound.onclick=async()=>{
  audio ??= new AudioContext()
  const enabled=sound.getAttribute('aria-pressed')!=='true'
  if(enabled){ await audio.resume();tone(440);setTimeout(()=>tone(660,.33),90) }
  else await audio.suspend()
  sound.setAttribute('aria-pressed',String(enabled))
  sound.querySelector('.sound-label span').textContent=enabled?'on':'off'
}
document.addEventListener('click',e=>{if(!sound.contains(e.target) && e.target.closest('a,button')) tone(510)})
$$('nav a,.card').forEach((a,i)=>a.onpointerenter=()=>tone(300+i*52,.09))

const label=$('#copy span')
const email=label.textContent
let copyTimer
$('#copy').onclick=async()=>{
  try {
    await navigator.clipboard.writeText(email)
    label.textContent='Email copied!'
  } catch {
    label.textContent=email
    const range=document.createRange()
    range.selectNodeContents(label)
    getSelection().removeAllRanges()
    getSelection().addRange(range)
    if(document.execCommand('copy')) label.textContent='Email copied!'
  }
  clearTimeout(copyTimer)
  copyTimer=setTimeout(()=>label.textContent=email,2200)
}

function choreography(view){
  const media=gsap.matchMedia()
  if(!reduced){
    if(view){
      gsap.to(view,{exit:1,ease:'none',scrollTrigger:{trigger:'#home',start:'top top',end:'bottom top',scrub:.35}})
      gsap.fromTo(view,{enter:0},{enter:1,ease:'none',scrollTrigger:{trigger:'#stem',start:'top bottom',end:'top top',scrub:.35}})
    }
    media.add('(min-width:761px) and (min-height:680px)',()=>{
      const items=$$('.skills article')
      let last=-1
      const update=progress=>{
        const index=Math.min(2,Math.floor(progress*3))
        if(last===index)return
        items.forEach((item,i)=>item.classList.toggle('muted',i!==index))
        last=index
      }
      update(0)
      const pin=ScrollTrigger.create({
        trigger:'#stem',start:'top top',end:'+=180%',pin:true,anticipatePin:1,
        onUpdate:self=>{update(self.progress);if(view)view.phase=self.progress}
      })
      return ()=>{pin.kill(); items.forEach(item=>item.classList.remove('muted'));if(view)view.phase=0}
    })
    media.add('(max-width:760px), (max-height:679px)',()=>{
      if(view)gsap.to(view,{phase:1,ease:'none',scrollTrigger:{trigger:'#bench',start:'top 80%',end:'bottom 20%',scrub:true}})
    })
    $$('.stats strong').forEach(counter=>{
      gsap.from(counter,{innerText:0,duration:1.25,snap:{innerText:1},ease:'power2.out',scrollTrigger:{trigger:'.stats',start:'top 90%',once:true}})
    })
    $$('.card').forEach(card=>gsap.from(card,{y:32,opacity:0,duration:.65,clearProps:'opacity,y',scrollTrigger:{trigger:card,start:'top 96%',once:true}}))
  }
  for(const link of $$('#sections a[href^="#"]')){
    ScrollTrigger.create({trigger:link.hash,start:'top 35%',end:link.hash==='#contact'?'bottom top':'bottom 35%',onToggle:s=>link.classList.toggle('current',s.isActive)})
  }
  ScrollTrigger.refresh()
  lenis?.resize()
  if(location.hash)jump(location.hash,true)
}

async function init(){
  const canvas=document.createElement('canvas')
  const context=canvas.getContext('webgl2',{alpha:true,antialias:true,powerPreference:'low-power'})
  const view={ exit:0, phase:0, enter:reduced?1:0 }
  const ready=(context ? import('./scene.js') : Promise.reject(new Error('WebGL2 unavailable'))).then(async module=>{
    progress(68)
    await module.mountScene(reduced,lifetime.signal,view,canvas,context)
    progress(94)
  }).catch(err=>{
    console.warn('Static preview:',err.message)
    const stage=$('#stage')
    stage.classList.add('static')
    stage.removeAttribute('tabindex')
    stage.setAttribute('aria-label','VM-01 robot')
  })
  // Bound the wait even when WebGL is unavailable or the model loads slowly.
  const loaded=Promise.all([document.fonts.ready,ready])
  await Promise.race([loaded,new Promise(resolve=>setTimeout(resolve,1800))])
  progress(100)
  loader.hidden=true
  if(!reduced) {
    gsap.from('h1 b',{yPercent:115,stagger:.085,duration:.79,ease:'power4.out'})
    gsap.from('.intro .kicker,.intro p,.intro .actions',{opacity:0,y:16,duration:.66,stagger:.09,ease:'power3.out'})
  }
  choreography(context?view:null)
}
init()
motion.addEventListener('change',()=>location.reload())
window.addEventListener('pagehide',e=>{
  if(e.persisted)return
  lifetime.abort()
  gsap.ticker.remove(tick)
  lenis?.destroy()
  audio?.close()
  ScrollTrigger.killAll()
})
