import * as T from 'three'
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js'
import { makeRobot } from './robot.js'

// To replace VM-01, set this to a file in public/studio-models/, e.g. 'robot.glb'.
// Export facing +Z, Y up. Optional Draco decoder files go in public/studio-models/draco/.
const modelFile = ''
async function loadAsset() {
  const { GLTFLoader } = await import('three/addons/loaders/GLTFLoader.js')
  const { DRACOLoader } = await import('three/addons/loaders/DRACOLoader.js')
  const models = new URL(document.getElementById('stage').dataset.models, document.baseURI)
  const draco = new DRACOLoader().setDecoderPath(new URL('draco/',models).href)
  try {
    const { scene: asset } = await new GLTFLoader().setDRACOLoader(draco).loadAsync(new URL(modelFile,models).href)
    const bounds = new T.Box3().setFromObject(asset)
    const root = new T.Group()
    root.scale.setScalar(4.35 / Math.max(...bounds.getSize(new T.Vector3()).toArray()))
    asset.position.sub(bounds.getCenter(new T.Vector3()))
    root.add(asset)
    // Optionally name parts Front, Back, Left, Right in Blender (parent axes = world axes).
    const parts = Object.entries({Front:[0,0,1],Back:[0,0,-1],Left:[-1,0,0],Right:[1,0,0]})
      .map(([name,axis]) => {
        const mesh = asset.getObjectByName(name)
        if (mesh) return {mesh,start:mesh.position.clone(),axis:new T.Vector3(...axis)}
      }).filter(Boolean)
    document.querySelector('#explode').hidden = !parts.length
    return {root,pose(t){for(const p of parts)p.mesh.position.copy(p.start).addScaledVector(p.axis,t/root.scale.x)}}
  } finally { draco.dispose() }
}

export async function mountScene(reduced, signal, scroll, canvas, context) {
  const stage = document.querySelector('#stage')
  const bench = document.querySelector('#bench')
  const controls = document.querySelector('.controls')
  const explode = document.querySelector('#explode')
  const on = (el,event,fn) => el.addEventListener(event,fn,{signal})
  const lite = matchMedia('(max-width: 760px), (pointer: coarse)').matches
  const renderer = new T.WebGLRenderer({canvas,context,alpha:true})
  canvas.setAttribute('aria-hidden','true')
  const scene = new T.Scene()
  const camera = new T.PerspectiveCamera(32,1,.1,50)
  const environment = new RoomEnvironment()
  const pm = new T.PMREMGenerator(renderer)
  const map = pm.fromScene(environment, .04)
  scene.environment = map.texture
  scene.environmentIntensity = .44
  pm.dispose()
  environment.dispose()
  const light = (hex, power, ...xyz)=>{
    const lamp = new T.DirectionalLight(hex,power)
    lamp.position.set(...xyz)
    scene.add(lamp)
  }
  light(0xfff4e1,1.95,-4,5,5)
  light(0x4fefff,2.7,3,.65,-4)
  light(0xff7a32,1.95,-4,-.5,-3)
  light(0x9ec7ff,.53,1,-4,1)
  let model
  if(modelFile) {
    try { model = await loadAsset() }
    catch(err) { console.warn('Using built-in model',err) }
  }
  model ??= makeRobot(lite)
  scene.add(model.root)
  const dots = new T.BufferGeometry()
  const coords = []
  for(let i=0;i<(lite?40:115);i++) coords.push((Math.random()-.5)*7,(Math.random()-.5)*7,Math.random()*3-2)
  dots.setAttribute('position',new T.Float32BufferAttribute(coords,3))
  const dust = new T.Points(dots,new T.PointsMaterial({color:0x90ecff,opacity:.55,size:.014,transparent:true}))
  scene.add(dust)

  let active, lost = false, frame = 0, then = 0, time = 0
  let drag, x = 0, y = 0, tilt = 0, turn = 0, open = 0, target = 0
  const clamp = T.MathUtils.clamp
  const ease = (v,to,rate) => Math.abs(v-to)<.0001 ? to : v+(to-v)*rate
  function render(now) {
    frame = 0
    if(!active || lost || document.hidden || signal.aborted) return
    const dt = Math.min(.05,(now-then)/1000)
    then = now
    if(!reduced) time += dt
    const rate = reduced ? 1 : 1-Math.exp(-dt*9)
    const second = active===bench
    const exit = second ? 0 : scroll.exit
    const phase = second ? scroll.phase : 0
    const entrance = second ? scroll.enter : 1
    const spread = second ? .92*Math.sin(Math.PI*phase)+.08 : target
    open = ease(open,spread,rate)
    tilt = ease(tilt,second?0:x,rate)
    turn = ease(turn,second?0:y,rate)
    const bob = Math.sin(time*1.55)
    model.root.position.y = -.14 + bob*.056 + exit*.38
    const twist = second ? 1.4*(1-entrance) - 2.06*phase*phase : 0
    model.root.rotation.set(.19+tilt+.1*exit+.23*phase,-.56+turn+exit*1.25+twist-.18*open+.035*Math.sin(time*.92),-.106+.025*bob+.17*phase,'YXZ')
    model.pose(open,time)
    dust.rotation.z = time*.018
    camera.position.set(exit*1.35,phase*1.28, (10.82 + 3.2*open + exit*2 + (1-entrance)*2.4) / Math.min(1,camera.aspect))
    camera.lookAt(-.03+exit*.35,-.015+.4*phase,0)
    renderer.render(scene,camera)
    if(!reduced) request()
  }
  function request() {
    if(active && !frame && !lost && !document.hidden) frame = requestAnimationFrame(render)
  }
  function resize() {
    if (!active) return
    const w = active.clientWidth, h = active.clientHeight
    if(!w || !h) return
    renderer.setPixelRatio(Math.min(devicePixelRatio,2,lite?1.45:1.75,1350/Math.max(w,h)))
    renderer.setSize(w,h,false)
    camera.aspect = w/h
    camera.updateProjectionMatrix()
    request()
  }
  const sizes = new ResizeObserver(resize)
  sizes.observe(stage)
  sizes.observe(bench)
  const visible = new Set()
  function activate() {
    const next = visible.has(stage) ? stage : visible.has(bench) ? bench : null
    if(next===active) return
    active?.classList.remove('ready')
    active = next
    if(active && !lost) {
      active.append(canvas)
      active.classList.add('ready')
      resize()
    } else canvas.remove()
  }
  const observer = new IntersectionObserver(entries=>{
    for(const e of entries) e.isIntersecting ? visible.add(e.target) : visible.delete(e.target)
    activate()
  })
  observer.observe(stage)
  observer.observe(bench)
  function reset() {
    x=y=target=0
    explode.setAttribute('aria-pressed','false')
    request()
  }
  on(stage,'pointerdown',e=>{
    if(!e.isPrimary || e.button!==0) return
    stage.setPointerCapture(e.pointerId)
    drag={x:e.clientX,y:e.clientY,tilt:x,turn:y}
  })
  on(stage,'lostpointercapture',()=>{drag=null})
  on(window,'pointermove',e=>{
    if(active!==stage || !e.isPrimary) return
    if(drag) {
      y=drag.turn+(e.clientX-drag.x)*.012
      x=clamp(drag.tilt+(e.clientY-drag.y)*.009,-1,1)
    } else if(!reduced && e.pointerType==='mouse' && Math.abs(y)<.27 && Math.abs(x)<.16) {
      y=(e.clientX/innerWidth-.5)*.43
      x=(e.clientY/innerHeight-.5)*.24
    }
    request()
  })
  on(stage,'keydown',e=>{
    if (!['ArrowLeft','ArrowRight','ArrowDown','ArrowUp','Home'].includes(e.key)) return
    e.preventDefault()
    if(e.key==='Home') reset()
    else if(e.key==='ArrowLeft' || e.key==='ArrowRight') y+=e.key==='ArrowLeft'?-.28:.28
    else x=clamp(x+(e.key==='ArrowUp'?-.21:.21),-1,1)
    request()
  })
  on(stage,'dblclick',reset)
  on(document.querySelector('#resetView'),'click',reset)
  on(explode,'click',()=>{
    target=1-target
    explode.setAttribute('aria-pressed',String(!!target))
    request()
  })
  controls.hidden=false
  on(document,'visibilitychange',request)
  on(canvas,'webglcontextlost',e=>{
    e.preventDefault()
    lost=true
    active?.classList.remove('ready')
    controls.hidden=true
  })
  on(canvas,'webglcontextrestored',()=>{
    lost=false
    controls.hidden=false
    if(active){ active.append(canvas);active.classList.add('ready');resize() }
  })
  signal.addEventListener('abort',()=>{
    observer.disconnect()
    sizes.disconnect()
    cancelAnimationFrame(frame)
    const resources = new Set()
    scene.traverse(obj=>{
      if(obj.geometry) resources.add(obj.geometry)
      if(obj.material) for(const m of [obj.material].flat()){
        resources.add(m)
        for(const value of Object.values(m)) if(value?.isTexture) resources.add(value)
      }
    })
    for(const resource of resources) resource.dispose()
    model.dispose?.()
    map.dispose()
    renderer.dispose()
    canvas.remove()
  },{once:true})
}
