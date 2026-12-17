import * as T from 'three'
import { RoundedBoxGeometry } from 'three/addons/geometries/RoundedBoxGeometry.js'
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js'

const half = Math.PI / 2

// Each moving assembly is batched by material, including its screws and vents.
function batch(group) {
  const batches = new Map()
  for (const child of [...group.children]) {
    child.updateMatrix()
    const source = child.geometry
    const geo = source.index ? source.toNonIndexed() : source
    geo.applyMatrix4(child.matrix)
    if (source !== geo) source.dispose()
    if (!batches.has(child.material)) batches.set(child.material, [])
    batches.get(child.material).push(geo)
    group.remove(child)
  }
  for (const [mat, parts] of batches) {
    group.add(new T.Mesh(mergeGeometries(parts), mat))
    parts.forEach(part => part.dispose())
  }
}

function print(w, h, draw) {
  const canvas = document.createElement('canvas')
  canvas.width = w
  canvas.height = h
  draw(canvas.getContext('2d'))
  const map = new T.CanvasTexture(canvas)
  map.colorSpace = T.SRGBColorSpace
  map.anisotropy = 4
  return new T.MeshBasicMaterial({ map, transparent: true, depthWrite: false })
}

function display(mood) {
  return print(1024, 640, ctx => {
    ctx.beginPath()
    ctx.roundRect(0, 0, 1024, 640, 147)
    ctx.clip()
    const shade = ctx.createRadialGradient(480, 310, 80, 480, 310, 570)
    shade.addColorStop(0, '#08232e')
    shade.addColorStop(.75, '#06151f')
    shade.addColorStop(1, '#020408')
    ctx.fillStyle = shade
    ctx.fillRect(0, 0, 1024, 640)
    ctx.fillStyle = '#21677344'
    for (let y = 0; y < 640; y += 8) for (let x = 0; x < 1024; x += 8) ctx.fillRect(x, y, 3, 3)
    ctx.fillStyle = '#60faff'
    ctx.shadowColor = '#00edff'
    ctx.shadowBlur = 46
    ctx.beginPath()
    for (const x of [318, 706]) {
      if (mood === 'blink') ctx.roundRect(x-60, 278, 120, 26, 13)
      else ctx.roundRect(x-46, 158, 92, 196, 46)
    }
    ctx.fill()
    ctx.strokeStyle = '#6efaff'
    ctx.lineWidth = 31
    ctx.lineCap = 'round'
    ctx.beginPath()
    ctx.moveTo(428, 405)
    ctx.bezierCurveTo(454, 481, 570, 481, 596, 405)
    ctx.stroke()
    ctx.shadowBlur = 0
    ctx.fillStyle = '#02071538'
    for (let i = 0; i < 640; i += 6) ctx.fillRect(0, i, 1024, 2)
    const shine = ctx.createLinearGradient(0, 0, 90, 280)
    shine.addColorStop(0, '#bae9ff38')
    shine.addColorStop(1, '#719ab400')
    ctx.fillStyle = shine
    ctx.beginPath()
    ctx.moveTo(0,0)
    ctx.lineTo(970,0)
    ctx.quadraticCurveTo(280, 80, 0, 478)
    ctx.fill()
  })
}

export function makeRobot(lite) {
  const root = new T.Group()
  const front = new T.Group(), back = new T.Group(), core = new T.Group(), base = new T.Group()
  const ears = [new T.Group(), new T.Group()]
  root.add(front, back, core, base, ...ears)
  const metal = (color, metalness = .18, roughness = .38) => new T.MeshStandardMaterial({color, metalness, roughness})
  const light = color => new T.MeshBasicMaterial({color})
  const ivory = metal(0xe1e5e3, .26), porcelain = metal(0xf0efe6)
  const rubber = metal(0x0d121a, .15, .54), iron = metal(0x353d49, .76, .3)
  const silver = metal(0xa6b5bc, .88, .24), orange = metal(0xff6009, .14, .33)
  const orangeLed = light(0xff9630), cyan = light(0x43faff), black = metal(0x030609)
  const n = lite ? 24 : 48
  function part(parent, geometry, mat, x, y, z, rx=0, ry=0, rz=0) {
    const mesh = new T.Mesh(geometry, mat)
    mesh.position.set(x,y,z)
    mesh.rotation.set(rx,ry,rz)
    parent.add(mesh)
    return mesh
  }
  function box(g, mat, w,h,d,r, ...pos) {
    return part(g, r ? new RoundedBoxGeometry(w,h,d, r>.13 ? (lite?3:6) : 2,r) : new T.BoxGeometry(w,h,d), mat, ...pos)
  }
  function disc(g, mat, radius, length, ...pos) {
    return part(g,new T.CylinderGeometry(radius,radius,length,radius<.1?12:n),mat,...pos)
  }
  function ring(g, mat, radius, tube, ...pos) {
    return part(g,new T.TorusGeometry(radius,tube,8,n),mat,...pos)
  }
  function cable(g, mat, width, points) {
    const path = new T.CatmullRomCurve3(points.map(p=>new T.Vector3(...p)))
    part(g,new T.TubeGeometry(path, lite?22:48,width,lite?7:12),mat,0,0,0)
  }
  // Shallow plates need a corner radius larger than half their thickness.
  function plate(g, mat, w,h,d,r,b,x,y,z) {
    const s = new T.Shape()
    const a=w/2-r, c=h/2-r
    s.absarc(a,c,r-b,0,half)
    s.absarc(-a,c,r-b,half,2*half)
    s.absarc(-a,-c,r-b,2*half,3*half)
    s.absarc(a,-c,r-b,3*half,4*half)
    s.closePath()
    return part(g,new T.ExtrudeGeometry(s,{depth:d-2*b,bevelThickness:b,bevelSize:b,bevelSegments:4,curveSegments:lite?4:8}),mat,x,y,z-d/2+b)
  }
  // Enamel housing, screen surround and gasket.
  box(back,ivory,3.45,2.79,1.76,.42,0,0,-.25)
  plate(back,iron,3.27,2.63,.16,.49,.06,0,0,-1.09)
  plate(back,rubber,2.92,2.26,.12,.4,.05,0,0,-1.18)
  for(let i=-6;i<=6;i++) box(back,iron,.105,1.34,.09,.04,i*.174,0,-1.25)
  plate(core,rubber,3.41,2.75,.27,.46,.075,0,0,.575)
  plate(core,iron,3.33,2.63,.13,.42,.055,0,0,.73)
  plate(front,porcelain,3.52,2.84,.72,.49,.18,0,0,.962)
  plate(front,iron,3.21,2.27,.14,.45,.052,0,.102,1.313)
  plate(front,rubber,3.155,2.207,.17,.425,.057,0,.11,1.359)
  plate(front,black,2.968,2.025,.115,.391,.05,0,.11,1.413)
  const normal = display(), blink = display('blink')
  const face = part(root,new T.PlaneGeometry(2.856,1.906),normal,0,.115,1.475)
  // Identification and small controls on the lower lip.
  const ink = print(512,96, ctx=>{
    ctx.fillStyle='#17202a'
    ctx.font='900 88px monospace'
    ctx.fillText('VM–01',0,79)
    for(let i=0;i<18;i++) ctx.fillRect(320+10*i,14,i%3===0?7:3,62)
  })
  part(front,new T.PlaneGeometry(.705,.131),ink,-.933,-1.119,1.326)
  for(let i=0;i<3;i++){
    box(front,iron,.202,.122,.045,.02,.697+i*.223,-1.108,1.322)
    box(front,i===2?orange:rubber,.163,.081,.051,.02,.697+i*.223,-1.108,1.348)
  }
  disc(front,iron,.056,.03,.408,-1.11,1.329,half)
  disc(front,cyan,.037,.036,.408,-1.11,1.331,half)
  for(const side of [-1,1]){
    for(const v of [-1,1]){
      disc(front,iron,.044,.02,side*1.505,v*1.137,1.32,half)
      box(front,silver,.052,.012,.006,0,side*1.505,v*1.137,1.332,0,0,side*.7)
    }
    // Orange shock mounts, machined earpieces and slotted centres.
    const ear = ears[side>0?1:0]
    function cap(mat,r,len,x) {disc(ear,mat,r,len,side*x,.08,-.015,0,0,half)}
    cap(rubber,.84,.23,1.73)
    cap(iron,.78,.20,1.83)
    cap(orange,.725,.235,1.965)
    ring(ear,orange,.662,.061,side*2.073,.08,-.015,0,half)
    cap(rubber,.548,.08,2.089)
    cap(iron,.47,.072,2.13)
    cap(black,.367,.049,2.158)
    ring(ear,cyan,.333,.014,side*2.185,.08,-.015,0,half)
    for(let i=-2;i<=2;i++)box(ear,iron,.039,.35-.045*Math.abs(i),.041,.013,side*2.19,.08,i*.088-.015,.26)
    for(let i=0;i<6;i++){
      const angle = i*Math.PI/3
      disc(ear,iron,.033,.027,side*2.095,.08+.607*Math.sin(angle),.607*Math.cos(angle)-.015,0,0,half)
    }
    for(let i=0;i<5;i++){
      box(back,rubber,.045,.26,.069,.02,side*1.724,.98,-.55+i*.19,-.32)
      box(back,iron,.075,.03,.58,.014,side*(.28+i*.162),1.394,-.23)
    }
    box(front,orange,.051,.51,.196,.024,side*1.762,-.53,.908)
    // Return leads are routed behind each ear and into the lower chassis.
    cable(back, rubber, .096, [[side*1.51,-.39,-.48],[side*1.9,-.83,-.63],[side*1.87,-1.48,-.48],[side*1.4,-1.68,-.23],[side*.82,-1.49,-.21]])
    cable(back, orange, .066, [[side*1.86,-.35,-.12],[side*2.04,-.97,-.05],[side*1.85,-1.57,.04],[side*1.39,-1.78,.12],[side*.83,-1.53,.12]])
  }
  // Telescopic aerial and status beacon.
  disc(back,rubber,.227,.1,1.155,1.414,-.478)
  disc(back,orange,.183,.166,1.155,1.505,-.478)
  disc(back,iron,.119,.18,1.155,1.611,-.478)
  disc(back,silver,.046,.643,1.155,1.985,-.478)
  disc(back,iron,.073,.125,1.155,2.26,-.478)
  part(back,new T.SphereGeometry(.164,n,18),orange,1.155,2.425,-.478)
  disc(back,orangeLed,.166,.035,1.155,2.425,-.478)
  // Secondary orange top switch.
  box(back,iron,.52,.07,.333,.032,-1,1.399,.016)
  box(back,orange,.394,.124,.25,.042,-1,1.477,.016)
  // Visible electronics when separated.
  plate(core,metal(0x07545a),2.94,2.25,.1,.28,.04,0,0,.8)
  box(core,rubber,1.08,1.06,.127,.045,0,0,.883)
  box(core,silver,.84,.84,.136,.035,0,0,.914)
  for(let i=-4;i<=4;i++){
    box(core,iron,.057,.693,.167,.019,i*.086,0,.991)
    for(const s of [-1,1]) {
      box(core,orangeLed,.025,.36,.02,0,i*.219,.857*s,.86)
      box(core,rubber,.43,.154,.105,.012,s*.993,i*.205,.899)
    }
  }
  for(const [mat,r,h,y] of [[rubber,1.05,.19,-1.445],[iron,.92,.18,-1.565],[black,.81,.185,-1.69],[cyan,.802,.059,-1.733],[iron,.835,.11,-1.811],[rubber,.69,.117,-1.908],[cyan,.53,.054,-1.97]])disc(base,mat,r,h,0,y,.085)
  for(let i=0;i<24;i++){
    const a = Math.PI*i/12
    box(base,rubber,.067,.12,.062,.009,.907*Math.sin(a),-1.564,.085+.907*Math.cos(a),0,a)
  }
  root.children.filter(o=>o.isGroup).forEach(batch)
  return {
    root,
    pose(open, time) {
      back.position.z = -.78*open
      front.position.z = 1.73*open
      front.position.y = -.34*open
      face.position.z = 1.475+front.position.z
      face.position.y = .115+front.position.y
      face.material = time%5.5 > 5.36 ? blink : normal
      ears[0].position.x = -.73*open
      ears[1].position.x = .73*open
      base.position.y = -.55*open
    },
    dispose() {
      for (const mat of [normal,blink]) {mat.map.dispose(); mat.dispose()}
    }
  }
}
