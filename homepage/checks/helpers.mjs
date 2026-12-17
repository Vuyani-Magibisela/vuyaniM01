import { chromium } from 'playwright-core'
import { mkdirSync } from 'node:fs'

const output = '../tmp/homepage'
mkdirSync(output,{recursive:true})
export const origin = 'http://127.0.0.1:8090'
export const browser = await chromium.launch({channel:'chrome',headless:true,args:['--enable-unsafe-swiftshader']})
export const failures=[]
export async function create(options={}){
  const page=await browser.newPage({viewport:{width:1440,height:900},...options})
  page.on('pageerror',e=>failures.push(e.message))
  page.on('response',r=>{
    if(r.url().startsWith(origin) && r.status()>=400) failures.push(r.status()+' '+r.url())
  })
  // Exercise the local application without sending analytics, ads or form data.
  await page.route('**/*',route=>{
    const request=route.request()
    if(new URL(request.url()).origin!==origin) return route.fulfill({status:204})
    if(!['GET','HEAD'].includes(request.method()))return route.abort()
    return route.continue()
  })
  page.setDefaultTimeout(12000)
  return page
}
export async function snap(page,name){
  await page.screenshot({path:output+'/'+name+'.png'})
}
