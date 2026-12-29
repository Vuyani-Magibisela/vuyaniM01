import {test} from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import {spawnSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';

// Runs the real launcher against a stand-in bridge that reports one error and then
// carries on, as the bridge does after a failed sync. Windows only: the launcher is PowerShell.
test('launcher keeps the bridge running after an error and logs the error',{skip:process.platform!=='win32'},async()=>{
    const dir=await fs.mkdtemp(path.join(os.tmpdir(),'worklog-run-'));
    try{
        await fs.copyFile(path.join(path.dirname(fileURLToPath(import.meta.url)),'run.ps1'),path.join(dir,'run.ps1'));
        await fs.writeFile(path.join(dir,'bridge.mjs'),
            "console.log('first sync');console.error('fetch failed');"+
            "await new Promise(r=>setTimeout(r,500));console.log('second sync');");
        const run=spawnSync('powershell.exe',['-NoProfile','-NonInteractive','-ExecutionPolicy','Bypass',
            '-File',path.join(dir,'run.ps1'),'-NodePath',process.execPath],{encoding:'utf8',timeout:60000});
        const log=(await fs.readFile(path.join(dir,'bridge.log'))).toString(/\0/.test(await fs.readFile(path.join(dir,'bridge.log'),'latin1'))?'utf16le':'utf8');
        assert.match(log,/fetch failed/,'the error is written to the log');
        assert.match(log,/second sync/,'the bridge keeps running after the error');
        assert.equal(run.status,0);
    }finally{await fs.rm(dir,{recursive:true,force:true});}
});
