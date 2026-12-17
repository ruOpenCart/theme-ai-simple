window.ocnMenuTree = function (form, preview, changed) {
  'use strict'
  const root = form.querySelector('[data-tree-editor]')
  const el = key => root.querySelector('[data-' + key + ']')
  const labels = JSON.parse(root.dataset.strings)
  const language = root.dataset.language
  const field = form.elements.namedItem('tree')
  const list = el('tree-list')
  const inspector = el('inspector')
  const name = el('tree-name')
  const search = el('target-search')
  const titles = [...root.querySelectorAll('[data-tree-title]')]
  const inputs = [...root.querySelectorAll('[data-node-label]')]
  const placements = form.elements.namedItem('placements')
  const icons = {link:'link', group:'folder', category:'layer-group', information:'file-lines', manufacturer:'tag'}
  const nodes = JSON.parse(field.value)
  const collapsed = new WeakSet()
  const rows = new Map()
  let selected = nodes[0], timer, request, generated = []
  const empty = type => ({type, labels:{}, status:1, children:[]})
  const targetType = item => ['category','manufacturer','information'].includes(item.type)
  const title = (item, lang = language) => item.labels[lang] || item.target || (item.id ? labels.unavailable : Object.values(item.labels).find(Boolean)) || labels.empty
  const height = item => 1 + Math.max(0, ...item.children.map(height))
  function message(text = '') {
    el('tree-message').textContent = text
  }
  function entries(items = nodes, parent = null, depth = 0) {
    return items.flatMap((item, index) => [{item, parent, items, index, depth}, ...entries(item.children, item, depth+1)])
  }
  const locate = node => entries().find(entry => entry.item === node)
  function sync() {
    const title = Object.fromEntries(titles.map(input => [input.dataset.treeTitle, input.value]))
    field.value = JSON.stringify({name:name.value, title, nodes}, (key, value) => key === 'target' ? undefined : value)
    if (placements) {
      placements.value = JSON.stringify([...el('placement-list').children].map(row => ({
        layout_id:row.querySelector('[data-layout]').value,
        position:row.querySelector('[data-position]').value,
        sort_order:row.querySelector('[data-order]').value
      })))
      placements.disabled = placements.value === initialPlaces
    }
  }
  function place(data = {}) {
    const row = el('placement-template').content.firstElementChild.cloneNode(true)
    if (data.layout_id) {
      row.querySelector('[data-layout]').value = data.layout_id
      row.querySelector('[data-position]').value = data.position
      row.querySelector('[data-order]').value = data.sort_order
    }
    row.querySelector('[data-delete]').onclick = () => { row.remove(); update() }
    el('placement-list').append(row)
    return row
  }
  let initialPlaces = ''
  if (placements) {
    JSON.parse(placements.value).forEach(place)
    el('add-placement').onclick = () => { place().querySelector('select').focus(); update() }
    el('placement-list').addEventListener('input', () => update())
  }
  function committed() {
    if (placements) {
      initialPlaces = placements.value
      placements.disabled = true
    }
    const link = form.querySelector('[data-menu-index] .btn-primary')
    if (link) {
      link.querySelector('span').textContent = name.value.trim()
      link.querySelector('i').hidden = document.getElementById('input-status').checked
    }
  }
  function render() {
    const lang = preview.querySelector('[data-preview-language]').value
    const header = preview.querySelector('[data-preview-sections]')
    const grid = preview.querySelector('[data-preview-groups]')
    const heading = titles.find(input => input.dataset.treeTitle === lang)?.value
    header.textContent = heading || ''
    header.hidden = !heading
    header.style.color = 'white'
    grid.replaceChildren()
    function display(item, depth, parent) {
      if (!item.status) return
      const text = item.labels[lang] || item.target
      if (!text && !targetType(item) && Object.values(item.labels).some(Boolean)) return
      const container = parent || document.createElement('div')
      const line = document.createElement(depth ? 'span' : 'b')
      line.textContent = text || labels.empty
      line.style.paddingInlineStart = depth * 14 + 'px'
      container.append(line)
      if (!parent) grid.append(container)
      item.children.forEach(child => display(child, depth+1, container))
    }
    nodes.forEach(item => display(item, 0))
    preview.querySelector('[data-preview-screen]').hidden = !grid.childElementCount
    preview.querySelector('[data-preview-empty]').hidden = !!grid.childElementCount
    preview.querySelector('[data-preview-disabled]').hidden = document.getElementById('input-status').checked
  }
  function update(redraw = false) {
    sync()
    if (redraw) { draw(); inspect(); message() }
    changed()
  }
  function choose(item, focus = false) {
    selected = item
    message()
    for (const [node, row] of rows) {
      row.classList.toggle('selected', node === item)
      row.querySelector('.tree-pick').setAttribute('aria-pressed', String(node === item))
    }
    inspect()
    if (focus && item) rows.get(item)?.querySelector('.tree-pick').focus()
  }
  function draw() {
    rows.clear()
    list.replaceChildren()
    el('tree-empty').hidden = !!nodes.length
    el('count').textContent = entries().length
    function branch(items, depth) {
      for (const item of items) {
        if (Array.isArray(item.labels)) item.labels = {...item.labels}
        const row = document.createElement('div')
        row.className = 'tree-node'
        row.classList.toggle('nested', depth>0)
        row.classList.toggle('disabled', !item.status)
        row.classList.toggle('selected', item === selected)
        row.style.setProperty('--depth', depth)
        row.innerHTML = '<button type="button" data-grip><i class="fa-solid fa-grip-vertical"></i></button><button type="button" class="tree-pick"><i></i><span><strong></strong><small></small></span></button>'
        const handle = row.querySelector('[data-grip]')
        handle.title = labels.drag
        handle.setAttribute('aria-label', labels.drag + ' · ' + title(item))
        handle.onpointerdown = e => startDrag(e, item)
        const pick = row.querySelector('.tree-pick')
        pick.setAttribute('aria-pressed', String(selected === item))
        pick.querySelector('i').className = 'fa-solid fa-' + icons[item.type]
        pick.querySelector('strong').textContent = title(item)
        pick.querySelector('small').textContent = labels[item.type] + (item.children.length ? ' · ' + item.children.length : '')
        pick.onclick = () => {
          choose(item)
          if (inspector.getBoundingClientRect().top >= innerHeight) inspector.scrollIntoView({block:'center'})
        }
        if (item.children.length) {
          const fold = document.createElement('button')
          fold.type = 'button'
          fold.dataset.fold = ''
          fold.setAttribute('aria-label',labels.fold)
          fold.setAttribute('aria-expanded',String(!collapsed.has(item)))
          fold.innerHTML = '<i class="fa-solid fa-chevron-' + (collapsed.has(item)?'right':'down') + '"></i>'
          fold.onclick = () => {
            if (collapsed.has(item)) collapsed.delete(item)
            else collapsed.add(item)
            selected = item
            draw(); choose(item,true)
          }
          row.append(fold)
        }
        row.onkeydown = e => {
          const op = {ArrowUp:'up',ArrowDown:'down',ArrowLeft:'out',ArrowRight:'inside'}[e.key]
          if (!op || !e.altKey) return
          e.preventDefault(); choose(item); operate(op)
        }
        rows.set(item, row)
        list.append(row)
        if (!collapsed.has(item)) branch(item.children, depth+1)
      }
    }
    branch(nodes, 0)
  }
  function resetSearch() {
    clearTimeout(timer)
    request?.abort()
    el('targets').replaceChildren()
    el('generated').hidden = true
    generated = []
  }
  function inspect() {
    resetSearch()
    inspector.hidden = !selected
    if (!selected) return
    el('caption').textContent = title(selected)
    el('node-type').value = selected.type
    el('node-status').checked = !!selected.status
    el('href').value = selected.href || ''
    el('link-field').hidden = selected.type !== 'link'
    el('target-picker').hidden = el('target-hint').hidden = !targetType(selected)
    el('target-label').textContent = labels[selected.type]
    el('generate').hidden = selected.type !== 'category' || !selected.id
    search.value = selected.target || ''
    for (const input of inputs) input.value = selected.labels[input.dataset.nodeLabel] || ''
    const {items,index,depth} = locate(selected)
    const blocked = {up:index===0, down:index===items.length-1, inside:!index || depth+height(selected)>=4, out:!depth, add:depth>=3}
    inspector.querySelectorAll('[data-operation]').forEach(b=>b.disabled=!!blocked[b.dataset.operation])
  }
  function move(item, target, mode) {
    if (!target || target === item || entries(item.children).some(e=>e.item===target)) return
    const from = locate(item)
    const to = locate(target)
    if (to.depth+height(item)+(mode==='inside'?1:0)>4) return message(labels.limit)
    from.items.splice(from.index,1)
    if (mode==='inside') { target.children.push(item); collapsed.delete(target) }
    else to.items.splice(to.items.indexOf(target)+(mode==='after'?1:0),0,item)
    selected = item
    update(true)
    choose(item,true)
    message(labels.moved)
  }
  function add(parent) {
    if (entries().length>=100 || (parent && locate(parent).depth>=3)) return message(labels.limit)
    selected = empty('link')
    if (parent) { parent.children.push(selected); collapsed.delete(parent) }
    else nodes.push(selected)
    update(true)
    message()
    inputs.find(i=>i.dataset.nodeLabel===language)?.focus()
  }
  function operate(op) {
    if (!selected) return
    const {parent,items,index}=locate(selected)
    if (op==='del') {
      if (selected.children.length && !confirm(labels.remove)) return
      items.splice(index,1)
      selected = items[index] || items[index-1] || parent
      update(true)
      if (selected) choose(selected,true)
      else el('tree-add').focus()
    } else if (op==='add') add(selected)
    else if (op==='out') move(selected,parent,'after')
    else if (op==='down') move(selected,items[index+1],'after')
    else move(selected,items[index-1],op==='up'?'before':'inside')
  }
  function startDrag(event,item) {
    if (!event.isPrimary || event.button!==0) return
    event.preventDefault()
    const grip=event.currentTarget
    grip.setPointerCapture(event.pointerId)
    const floating=document.createElement('div')
    floating.className='tree-floating'
    floating.textContent=title(item)
    const invalid=new Set([item,...entries(item.children).map(e=>e.item)])
    let target, mode, frame, x=event.clientX, y=event.clientY
    function hit() {
      if (target) delete rows.get(target).dataset.drop
      const row=document.elementFromPoint(x,y)?.closest('.tree-node')
      target=[...rows.keys()].find(node=>rows.get(node)===row)
      if (!target || invalid.has(target)) {target=null;return}
      const box=row.getBoundingClientRect()
      const ratio=(y-box.top)/box.height
      mode=ratio<.26?'before':ratio>.74?'after':'inside'
      row.dataset.drop=mode
    }
    function scroll() {
      const speed=y<100?-10:y>innerHeight-50?10:0
      if (speed) {window.scrollBy(0,speed);hit()}
      frame=requestAnimationFrame(scroll)
    }
    grip.onpointermove=e=>{
      x=e.clientX;y=e.clientY
      if (!frame) {
        if (Math.hypot(x-event.clientX,y-event.clientY)<5) return
        document.body.append(floating)
        rows.get(item).classList.add('moving')
        frame=requestAnimationFrame(scroll)
      }
      floating.style.left=Math.min(x+12,innerWidth-floating.offsetWidth-6)+'px'
      floating.style.top=(y+12)+'px'
      hit()
    }
    const escape=e=>{if(e.key==='Escape') finish(false)}
    function finish(commit) {
      window.removeEventListener('keydown',escape)
      grip.onpointermove=grip.onpointerup=grip.onpointercancel=grip.onlostpointercapture=null
      if (grip.hasPointerCapture(event.pointerId)) grip.releasePointerCapture(event.pointerId)
      cancelAnimationFrame(frame)
      floating.remove()
      rows.get(item).classList.remove('moving')
      if (target) delete rows.get(target).dataset.drop
      if (commit && target) move(item,target,mode)
      else if (commit && !frame) choose(item,true)
    }
    window.addEventListener('keydown',escape)
    grip.onpointerup=()=>finish(true)
    grip.onpointercancel=grip.onlostpointercapture=()=>finish(false)
  }
  el('tree-add').onclick=()=>add()
  for(const button of inspector.querySelectorAll('[data-operation]')) button.onclick=()=>operate(button.dataset.operation)
  el('node-type').onchange=e=>{
    selected.type=e.target.value
    delete selected.id;delete selected.href;delete selected.target
    update(true)
    if (targetType(selected)) search.focus()
  }
  el('node-status').onchange=e=>{selected.status=Number(e.target.checked);update(true)}
  el('href').oninput=e=>{selected.href=e.target.value.trim();update()}
  for(const input of [name,...titles]) input.oninput=()=>update()
  for(const input of inputs) input.oninput=()=>{
    selected.labels[input.dataset.nodeLabel]=input.value
    el('caption').textContent=title(selected)
    draw();update()
  }
  async function query(parent) {
    resetSearch()
    message()
    const item=selected
    request=new AbortController()
    const {signal}=request
    const url=new URL(root.dataset.searchUrl,document.baseURI)
    url.searchParams.set('scope',item.type)
    url.searchParams.set('q',parent?'':search.value.trim())
    if (parent) url.searchParams.set('parent',item.id)
    try {
      const response=await fetch(url,{signal})
      const {items}=await response.json()
      if (signal.aborted || item!==selected) return
      if (!Array.isArray(items)) throw new Error()
      if (parent) {
        const existing=new Set(item.children.filter(n=>n.type==='category').map(n=>n.id))
        generated=items.filter(child=>!existing.has(child.id))
        if (!generated.length) return message(labels.noNew)
        const ul=el('generated').querySelector('ul')
        ul.replaceChildren()
        for (const child of generated) {
          const li=document.createElement('li')
          li.textContent=child.name
          ul.append(li)
        }
        el('generated').hidden=false
        return
      }
      if (!items.length) el('targets').textContent=labels.none
      for (const choice of items) {
        const button=document.createElement('button')
        button.type='button'
        button.className='list-group-item list-group-item-action'
        button.textContent=choice.name+' · #'+choice.id
        button.onclick=()=>{
          item.id=choice.id;item.target=choice.name
          update(true)
        }
        el('targets').append(button)
      }
    } catch { if (!signal.aborted) el('targets').textContent=labels.error }
  }
  search.onfocus=()=>{search.select();if(!search.value) query(false)}
  search.oninput=()=>{
    resetSearch()
    delete selected.id;delete selected.target
    el('generate').hidden=true
    draw();update()
    timer=setTimeout(()=>query(false),200)
  }
  search.onkeydown=e=>{
    if (e.key==='Escape') resetSearch()
    if (e.key==='Enter' || e.key==='ArrowDown') {e.preventDefault();el('targets').querySelector('button')?.focus()}
  }
  el('generate').onclick=()=>query(true)
  el('cancel-import').onclick=resetSearch
  el('append').onclick=()=>{
    if (entries().length+generated.length>100 || locate(selected).depth>=3) return message(labels.limit)
    for(const child of generated) selected.children.push({...empty('category'),id:child.id,target:child.name})
    collapsed.delete(selected);update(true)
  }
  draw()
  sync()
  committed()
  inspect()
  return {render,sync,committed}
}
