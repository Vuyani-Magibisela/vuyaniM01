import assert from 'node:assert/strict'
import { browser, create, failures, snap, origin } from './helpers.mjs'

const start = async page=>{
  await page.goto(origin,{waitUntil:'networkidle',timeout:30000})
  await page.waitForSelector('#loader[hidden]',{state:'attached'})
  await page.waitForTimeout(1150)
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false)
}
const nav=async (page,section)=>{
  if(await page.isVisible('#explore')) await page.click('#explore')
  else if(!await page.isVisible('#nav')) await page.click('#menu')
  await page.locator('nav a[href="#'+section+'"]').click()
  assert.equal(await page.isVisible('#sections'),false)
  await page.waitForFunction(id=>{
    const {top,bottom}=document.getElementById(id).getBoundingClientRect()
    return top<innerHeight*.65 && bottom>innerHeight*.5
  },section)
  await page.waitForTimeout(1300)
  console.log(section,await page.locator('#'+section).evaluate(el=>Math.round(el.getBoundingClientRect().top)))
}
try{
 const page=await create({colorScheme:'dark'})
 await start(page)
 await page.waitForSelector('#stage canvas')
 await snap(page,'desktop')
 const site='/'
 for (const route of ['projects','blog','clients','contact']){
   assert.ok(await page.isVisible(`.site-pages a[href="${site+route}"]`))
 }
 await page.click('#explore')
 await page.waitForTimeout(300)
 await snap(page,'explore')
 await page.keyboard.press('Escape')
 assert.equal(await page.isVisible('#sections'),false)
 assert.equal(await page.evaluate(()=>document.activeElement.id),'explore')
 const picker=page.getByRole('combobox',{name:'Colour theme'})
 const checkTheme=async (choice,colour)=>{
   assert.equal(await picker.inputValue(),choice)
   await page.waitForFunction(mode=>getComputedStyle(document.documentElement).colorScheme===mode,colour)
   assert.equal(await page.getAttribute('meta[name="theme-color"]','content'),colour==='light'?'#f7f9fc':'#090a0f')
 }
 await checkTheme('system','dark')
 await page.emulateMedia({colorScheme:'light'})
 await checkTheme('system','light')
 await picker.selectOption('light')
 await page.emulateMedia({colorScheme:'dark'})
 await checkTheme('light','light')
 await page.reload({waitUntil:'networkidle'})
 await checkTheme('light','light')
 await page.waitForSelector('#stage canvas')
 await page.waitForTimeout(1100)
 await snap(page,'desktop-light')
 await picker.selectOption('dark')
 await page.emulateMedia({colorScheme:'light'})
 await checkTheme('dark','dark')
 await picker.selectOption('system')
 await checkTheme('system','light')
 assert.equal(await page.evaluate(()=>localStorage.getItem('theme')),null)
 await page.locator('#stage').press('ArrowRight')
 await page.locator('#explode').click()
 await page.waitForTimeout(850)
 assert.equal(await page.getAttribute('#explode','aria-pressed'),'true')
 await page.click('#resetView')
 assert.equal(await page.getAttribute('#explode','aria-pressed'),'false')
 await page.click('#sound')
 assert.equal(await page.getAttribute('#sound','aria-pressed'),'true')
 await page.click('#sound')
 await nav(page,'work')
 assert.equal(await page.locator('.card').count(),4)
 for(const card of await page.locator('.card').all()){
   await card.click()
   await page.waitForSelector('dialog[open]')
   assert.equal(await page.innerText('#projectTitle'),await card.locator('strong').innerText())
   await page.keyboard.press('Escape')
   await page.waitForSelector('dialog',{state:'hidden'})
   await page.waitForTimeout(120)
 }
 await snap(page,'grid')
 await nav(page,'articles')
 const stories=page.locator('.story')
 const storyCount=await stories.count()
 assert.ok(storyCount<=3)
 if(storyCount)assert.equal(await page.getAttribute('.latest','href'),await stories.first().getAttribute('href'))
 else assert.equal(await page.locator('.latest').count(),0)
 for(const story of await stories.all()){
   assert.ok((await story.getAttribute('href')).startsWith(site+'blog/article/'))
   await story.locator('img').evaluate(el=>el.decode())
 }
 await snap(page,'articles')
 await nav(page,'stem')
 await page.waitForSelector('#bench canvas')
 await snap(page,'pinned')
 await page.mouse.wheel(0,810)
 await page.waitForTimeout(1450)
 await snap(page,'middle')
 assert.equal(await page.locator('.skills article:not(.muted) h3').innerText(),'Robotics & physical computing')
 await page.mouse.wheel(0,690)
 await page.waitForTimeout(1350)
 assert.equal(await page.locator('.skills article:not(.muted) h3').innerText(),'Blender & curriculum design')
 await nav(page,'platforms')
 await page.waitForTimeout(800)
 assert.deepEqual(await page.locator('.stats strong').allTextContents(),['100','44','2'])
 await nav(page,'contact')
 // Exercise the copy action without modifying the system clipboard.
 await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{value:{writeText:value=>window.copied=value}}))
 await page.click('#copy')
 assert.equal(await page.evaluate(()=>window.copied),'admin@vuyanimagibisela.co.za')
 await snap(page,'footer')
 await page.selectOption('#theme','dark')
 await page.locator('.site-pages a[href="/projects"]').click()
 await page.waitForSelector('.desktop-navigation')
 assert.equal(await page.getAttribute('html','data-theme'),'dark')
 await page.locator('#theme-toggle').click()
 assert.equal(await page.getAttribute('html','data-theme'),'light')
 await page.locator('.desktop-navigation a[href="/home"]').click()
 await page.waitForSelector('#stage canvas')
 await checkTheme('light','light')
 await page.close()

 const routes=await create({reducedMotion:'reduce'})
 for(const [path,selector] of Object.entries({
   '/home/index':'#stage','/clients':'.clients-section','/blog':'.blog-content',
   '/blog/resources':'h1','/contact':'#contactForm','/auth':'input[type=password]','/admin':'input[type=password]'
 })){
   const response=await routes.goto(origin+path,{waitUntil:'domcontentloaded'})
   assert.equal(response.status(),200,path)
   await routes.waitForSelector(selector)
   assert.equal(await routes.locator('#stage').count(),path.includes('home')?1:0)
   if(path==='/admin')assert.equal(new URL(routes.url()).pathname,'/auth')
   if(path==='/contact')assert.equal(await routes.getAttribute(selector,'method'),'POST')
 }
 await routes.close()

 const phone=await create({viewport:{width:390,height:844},hasTouch:true,isMobile:true,deviceScaleFactor:1.5,colorScheme:'light'})
 await start(phone)
 await snap(phone,'phone')
 await phone.selectOption('#theme','dark')
 await phone.waitForTimeout(350)
 await snap(phone,'phone-dark')
 await phone.selectOption('#theme','system')
 await phone.tap('#explode')
 assert.equal(await phone.getAttribute('#explode','aria-pressed'),'true')
 await phone.tap('#menu')
 await phone.waitForTimeout(350)
 await snap(phone,'mobile-nav')
 for (const route of ['projects','blog','clients','contact','blog/resources','auth']){
   assert.ok(await phone.isVisible(`.site-pages a[href="${site+route}"]`))
 }
 await nav(phone,'articles')
 await snap(phone,'phone-articles')
 await nav(phone,'work')
 await phone.locator('.card').first().tap()
 await phone.waitForTimeout(450)
 await snap(phone,'dialog')
 await phone.tap('.close')
 await phone.close()

 const still=await create({reducedMotion:'reduce',viewport:{width:320,height:680}})
 await still.addInitScript(()=>{
   const original=HTMLCanvasElement.prototype.getContext
   HTMLCanvasElement.prototype.getContext=function(kind,...args){
     return kind.startsWith('webgl')?null:original.call(this,kind,...args)
   }
 })
 await start(still)
 assert.equal(await still.isVisible('.controls'),false)
 assert.ok(await still.locator('#stage img').evaluate(el=>el.complete&&el.naturalWidth>0))
 assert.equal(await still.locator('.skills article.muted').count(),0)
 await snap(still,'fallback')
 for(const width of [320,375,411,760,761,920,921,991,1101,1200]){
   await still.setViewportSize({width,height:768})
   const gap=await still.evaluate(()=>{
     const elements=[...document.querySelectorAll('.bar > *')].filter(el=>el.offsetWidth)
     return Math.min(...elements.slice(1).map((el,i)=>el.getBoundingClientRect().left-elements[i].getBoundingClientRect().right))
   })
   assert.ok(gap>=6,`Header gap ${gap}px at width ${width}px`)
 }
 await still.close()
 assert.deepEqual(failures,[])
 console.log('Browser checks passed')
}finally{
 if(failures.length)console.log(failures)
 await browser.close()
}
