(() => {
  // Preserve single-line headings wherever they fit at a comfortable reading size.
  const singleLineTitles=[...document.querySelectorAll(".mission-one-line, .accounts-one-line")];
  if(singleLineTitles.length){
    function fitSingleLineTitles(){
      singleLineTitles.forEach(title=>{
        title.classList.remove("heading-wrap");
        title.style.fontSize="";
        const available=title.clientWidth;
        if(available<=0) return;
        const base=parseFloat(getComputedStyle(title).fontSize);
        const needed=title.scrollWidth;
        if(needed<=available+1) return;
        const fitted=base*available/needed*0.98;
        // Avoid unreadably small text on narrow cards and phones.
        const minimum=Math.max(15.5,base*0.86);
        if(fitted>=minimum){
          title.style.fontSize=fitted+"px";
          if(title.scrollWidth<=available+1) return;
        }
        title.style.fontSize="";
        title.classList.add("heading-wrap");
      });
    }
    let headingFrame=0;
    const scheduleTitleFit=()=>{
      if(headingFrame) return;
      headingFrame=requestAnimationFrame(()=>{headingFrame=0;fitSingleLineTitles()});
    };
    fitSingleLineTitles();
    window.addEventListener("resize",scheduleTitleFit,{passive:true});
    document.fonts?.ready.then(scheduleTitleFit);
  }
  // Responsive navigation
  const menu = document.querySelector(".menu-toggle");
  const nav = document.querySelector(".nav-links");
  if (menu && nav) {
    const close = () => { nav.classList.remove("open"); menu.setAttribute("aria-expanded","false"); };
    menu.addEventListener("click", () => {
      const open = nav.classList.toggle("open");
      menu.setAttribute("aria-expanded",String(open));
    });
    nav.querySelectorAll("a").forEach(a => a.addEventListener("click", close));
    document.addEventListener("keydown", e => {if(e.key === "Escape") close();});
    window.addEventListener("resize", () => { if(window.innerWidth>820) close(); });
  }
  // Region carousel
  const carousel = document.querySelector(".region-carousel");
  if(carousel){
    const viewport = carousel.querySelector(".region-viewport");
    const pages = [...carousel.querySelectorAll(".region-page")];
    const dots = [...carousel.querySelectorAll(".region-dot")];
    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
    let pageIndex = 0;
    const pageCount = pages.length;
    let inView = false;
    const entryDelay = 750;
    let timer = null;
    function setCurrent(index){
      pageIndex = index;
      dots.forEach((dot,i)=>{
        dot.classList.toggle("active",i===index);
        dot.setAttribute("aria-current",String(i===index));
        dot.hidden = i>=pageCount;
      });
    }
    function pageOffset(page){
      return viewport.scrollLeft + page.getBoundingClientRect().left - viewport.getBoundingClientRect().left;
    }
    function show(index, smooth=true){
      if(!pageCount)return;
      index = (index + pageCount) % pageCount;
      setCurrent(index);
      viewport.scrollTo({left:pageOffset(pages[index]), behavior:smooth && !reducedMotion.matches ? "smooth":"instant"});
    }
    // Start automatically on arrival at the region section; slide right, then left.
    function schedule(delay=4600){
      clearTimeout(timer);
      timer=null;
      if(pageCount<2 || !inView || document.hidden || reducedMotion.matches)return;
      timer=setTimeout(()=>{
        if(pageCount>1 && inView && !document.hidden && !reducedMotion.matches){
          const nextIndex = pageIndex===0 ? 1 : 0;
          show(nextIndex);
          // Return to the first group quickly, then keep the normal repeat delay.
          schedule(nextIndex===1 ? 1000 : 4600);
        }
      },delay);
    }
    carousel.querySelector(".region-prev").addEventListener("click",()=>{show(pageIndex-1);schedule(6000)});
    carousel.querySelector(".region-next").addEventListener("click",()=>{show(pageIndex+1);schedule(6000)});
    dots.forEach((dot,i)=>dot.addEventListener("click",()=>{show(i);schedule(6000)}));
    viewport.addEventListener("scroll",()=>{
      if(pageCount<2)return;
      let nearest=0,distance=Infinity;
      pages.slice(0,pageCount).forEach((page,i)=>{
        const delta=Math.abs(pageOffset(page)-viewport.scrollLeft);
        if(delta<distance){nearest=i;distance=delta;}
      });
      if(nearest!==pageIndex)setCurrent(nearest);
    },{passive:true});
    viewport.addEventListener("keydown",e=>{
      if(e.key==="ArrowRight" || e.key==="ArrowLeft"){
        e.preventDefault();show(pageIndex+(e.key==="ArrowRight"?1:-1));schedule(6000);
      }
    });
    viewport.addEventListener("pointerup",()=>schedule(6000),{passive:true});
    viewport.addEventListener("wheel",e=>{
      if(Math.abs(e.deltaX)>Math.abs(e.deltaY))schedule(6000);
    },{passive:true});
    // Start as soon as the visitor scrolls into the country cards. No hover
    // or pointer interaction is needed, including on touchscreens.
    function checkVisibility(){
      const rect = viewport.getBoundingClientRect();
      const screenHeight = window.innerHeight || document.documentElement.clientHeight;
      const stickyHeader = document.querySelector("header")?.getBoundingClientRect().bottom || 0;
      const visiblePixels = Math.min(rect.bottom,screenHeight) - Math.max(rect.top,stickyHeader,0);
      const visible = !viewport.hidden && rect.height>0 && visiblePixels>=Math.min(32,rect.height);
      if(visible===inView) return;
      inView = visible;
      if(!inView){
        clearTimeout(timer);
        timer=null;
        return;
      }
      schedule(entryDelay);
    }
    // A scroll listener also handles tall carousels on phones, where
    // intersection-ratio thresholds may never be reached.
    let visibilityFrame = 0;
    function queueVisibilityCheck(){
      if(visibilityFrame) return;
      visibilityFrame = requestAnimationFrame(()=>{
        visibilityFrame = 0;
        checkVisibility();
      });
    }
    if("IntersectionObserver" in window){
      new IntersectionObserver(queueVisibilityCheck,{threshold:0}).observe(viewport);
    }
    window.addEventListener("scroll",queueVisibilityCheck,{passive:true});
    window.addEventListener("load",queueVisibilityCheck,{once:true});
    document.addEventListener("visibilitychange",()=>{
      checkVisibility();
      schedule(entryDelay);
    });
    reducedMotion.addEventListener?.("change",()=>schedule(entryDelay));
    viewport.scrollTo({left:0,behavior:"instant"});
    setCurrent(0);
    checkVisibility();
    schedule(entryDelay);
    window.addEventListener("resize",()=>{
      show(pageIndex,false);
      queueVisibilityCheck();
    });
  }
  // Contact inquiry draft (local download, not a submission)
  document.querySelectorAll(".contact-form").forEach(form => form.addEventListener("submit", e => {
    e.preventDefault();
    if(!form.reportValidity()) return;
    const fd = new FormData(form);
    const body = ["Certoyd inquiry","", "Name: "+fd.get("name"), "Email: "+fd.get("email"), "Company Name: "+fd.get("company"), "Subject: "+fd.get("subject"), "", "Message:", fd.get("message")].join("\n");
    const url = URL.createObjectURL(new Blob([body], {type:"text/plain;charset=utf-8"}));
    const a = document.createElement("a"); a.href=url; a.download="Certoyd-inquiry.txt";
    document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
    form.querySelector(".form-status").textContent="Your inquiry draft has been downloaded. It has not been sent.";
  }));
  // Open a linked certification detail on direct navigation
  const target = location.hash && document.getElementById(decodeURIComponent(location.hash.slice(1)));
  if (target && target.tagName==="DETAILS") target.open=true;
})();
