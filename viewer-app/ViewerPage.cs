using System.Net;

namespace PlannerVaultViewer;

internal static class ViewerPage
{
    public static string BuildHtml(int pageCount, RedeemResult info)
    {
        string title = WebUtility.HtmlEncode($"{info.Subject} · {info.ClassName} — {info.Title}");
        return $$"""
            <!doctype html><html lang="en"><meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>{{title}}</title>
            <style>
            body{margin:0;background:#2b2f36;color:#fff;font:16px Segoe UI,Arial;user-select:none}
            header{position:sticky;top:0;background:#142849;padding:10px 16px;display:flex;gap:12px;align-items:center;flex-wrap:wrap}
            main{padding:20px;text-align:center} img{display:block;margin:auto;width:min(var(--page-width,1000px),100%);pointer-events:none}
            img[hidden]{display:none} button,input{font:inherit} input{width:4em}
            #toast{position:fixed;right:16px;bottom:16px;background:#87251e;padding:12px;border-radius:5px}
            @media print{body{display:none} }
            </style>
            <header><strong>{{title}}</strong><small>v{{info.Version}} · Confidential</small>
            <button id="previous">Previous</button><label>Page <input id="page" type="number" min="1" max="{{pageCount}}" value="1"> of {{pageCount}}</label>
            <button id="go">Go</button><button id="next">Next</button>
            <button id="minus" aria-label="Zoom out">−</button><button id="plus" aria-label="Zoom in">+</button></header>
            <main><p id="status" role="status"></p><img id="image" draggable="false" hidden></main>
            <div id="toast" role="status" hidden></div>
            <script>
            const page=document.querySelector('#page'), count={{pageCount}}, image=document.querySelector('#image');
            const status=document.querySelector('#status'), previous=document.querySelector('#previous'), next=document.querySelector('#next');
            let current=1, width=1000, reported=false, toastTimer;
            function openPage(number){
              current=number;
              page.value=number;
              previous.disabled=number===1;
              next.disabled=number===count;
              status.textContent='Loading page '+number+'…';
              image.hidden=true;
              image.alt='Planner page '+number;
              image.src='/page/'+number;
              window.scrollTo(0,0);
            }
            image.onload=()=>{
              status.textContent='';
              image.hidden=false;
              if(!reported){reported=true;window.chrome.webview.postMessage('rendered')}
            };
            image.onerror=()=>{status.textContent='Could not load this page. Select Go to try again.'};
            function go(){if(page.reportValidity())openPage(Number(page.value))}
            previous.onclick=()=>openPage(current-1);
            next.onclick=()=>openPage(current+1);
            document.querySelector('#go').onclick=go;
            page.onkeydown=e=>{if(e.key==='Enter')go()};
            function zoom(delta){width=Math.min(1800,Math.max(400,width+delta));image.style.setProperty('--page-width',width+'px')}
            document.querySelector('#minus').onclick=()=>zoom(-150);
            document.querySelector('#plus').onclick=()=>zoom(150);
            document.addEventListener('contextmenu',e=>e.preventDefault());
            window.pvToast=m=>{const t=document.querySelector('#toast');t.textContent=m;t.hidden=false;clearTimeout(toastTimer);toastTimer=setTimeout(()=>t.hidden=true,2500)};
            openPage(1);
            </script></html>
            """;
    }
}
