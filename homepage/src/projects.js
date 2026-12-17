import gsap from 'gsap'

const github='https://github.com/Vuyani-Magibisela/'
const projects=[
  {
    title:'Sci-Bono AI Learning Hub', category:'AI education / Full-stack', art:'ai.jpg',
    copy:'An online learning hub for Sci-Bono’s AI fluency programme. Learners follow structured lessons, while educators manage course material in a rich-text editor. The platform combines PHP and MySQL with a JavaScript interface and token-based authentication.',
    href:github+'sci-bono-aifluency'
  },
  {
    title:'Clubhouse LMS',category:'Learning management',art:'clubhouse.jpg',
    copy:'A learning management system for the Sci-Bono Clubhouse. It brings member information, learning activities and participation into one space for coordinators and learners. Built with PHP, MySQL, HTML, CSS and JavaScript.',
    href:github+'Sci-Bono_Clubhoue_LMS'
  },
  {
    title:'CTRL + ALT Footwear',category:'Blender / 3D concepts',art:'footwear.svg',
    copy:'Footwear concepts developed in Blender. The design study explores how the shape of a sole, the seams of an upper and the choice of materials change a shoe’s silhouette under studio lighting. The illustration above is a concept sketch.'
  },
  {
    title:'Python tools',category:'Django / PyQt6',art:'tools.svg',
    copy:'A collection of Python tools across two environments. Django supports shared browser workflows, while PyQt6 brings forms and task controls to the desktop. The illustrated interface shows how those two approaches fit together.',
    href:github
  }
]

export function setupProjects(lenis,reduced){
  const grid=document.querySelector('.projects')
  const dialog=document.getElementById('projectPreview')
  const detail=dialog.querySelector('.detail')
  const arrow='<svg aria-hidden="true"><use href="#arrow"/></svg>'
  let selected
  for(const project of projects){
    const {title,category,art,copy,href}=project
    const preview=`<span class="art"><img loading="lazy" src="${grid.dataset.images}/${art}" alt=""></span>`
    const button=document.createElement('button')
    button.className='card'
    button.setAttribute('aria-haspopup','dialog')
    button.innerHTML=`${preview}<span class="card-info"><small>${category}</small><strong>${title}</strong>${arrow}</span>`
    grid.append(button)
    if(!reduced && matchMedia('(hover:hover)').matches){
      button.onpointermove=e=>{
        const r=button.getBoundingClientRect()
        gsap.to(button,{rotationX:4*(.5-(e.clientY-r.top)/r.height),rotationY:5*((e.clientX-r.left)/r.width-.5),duration:.37,overwrite:'auto'})
      }
      button.onpointerleave=()=>gsap.to(button,{rotationX:0,rotationY:0,duration:.6,overwrite:'auto'})
    }
    button.onclick=()=>{
      selected=button
      detail.innerHTML=`${preview}<div class="detail-body"><small>${category}</small><h2 id="projectTitle">${title}</h2><p>${copy}</p>
        <a class="btn primary" href="${href || 'mailto:admin@vuyanimagibisela.co.za?subject=CTRL%20%2B%20ALT%20Footwear'}">${href?'View on GitHub':'Ask about this concept'} ${arrow}</a></div>`
      lenis?.stop()
      dialog.showModal()
      dialog.scrollTop=0
      if(!reduced)gsap.fromTo(dialog,{y:32,opacity:0},{y:0,opacity:1,duration:.34,ease:'power3.out'})
    }
  }
  dialog.querySelector('.close').onclick=()=>dialog.close()
  dialog.onclick=e=>{ if(e.target===dialog) dialog.close() }
  dialog.onclose=()=>{lenis?.start();selected.focus({preventScroll:true})}
}
