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
  const style = ['display', 'mobile', 'columns', 'more']
  const options = () => Object.fromEntries(style.map(key => {
    const value = el('tree-' + key).value
    return [key, key === 'columns' || key === 'more' ? Number(value) : value]
  }))
  const decorations = ['badge', 'caption'].flatMap(key =>
    [...root.querySelectorAll('[data-node-' + key + ']')].map(input => ({
      input, key, lang: input.getAttribute('data-node-' + key)
    }))
  )
  const icon = el('node-icon')
  const tone = el('node-tone')
  const pictures = ['logo','hover'].map(key => ({
    key, thumbKey:key === 'hover' ? 'hover_thumb' : 'thumb',
    file:el('node-' + key), thumb:el('node-' + key + '-thumb'),
    clear:el('node-' + key + '-clear'), picker:el('node-' + key + '-pick')
  }))
  const placements = form.elements.namedItem('placements')
  const icons = {link:'link', group:'folder', category:'layer-group', information:'file-lines', manufacturer:'tag', product:'box', selection:'boxes-stacked', banner:'image'}
  const leaf = type => ['product','selection','banner'].includes(type)
  const conditions = ['category','manufacturer']
  const selectors = ['device','page']
  const conditionsOf = item => [
    ...selectors.map(key => item[key] && [...el('node-'+key).options].find(option => option.value === item[key])?.textContent),
    ...conditions.map(key => item[key+'_id'] && (item[key+'_name'] || '#' + item[key+'_id']))
  ].filter(Boolean)
  const nodes = JSON.parse(field.value)
  const collapsed = new WeakSet()
  const rows = new Map()
  let selected = nodes[0], timer, request, generated = []
  const empty = type => ({
    type, labels:{}, status:1, icon:'', logo:'', hover:'', badge:{}, caption:{}, tone:'primary', children:[],
    device:'', page:'', category_id:0, manufacturer_id:0
  })
  const targetType = item => ['category','manufacturer','information','product'].includes(item.type)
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
    field.value = JSON.stringify({name:name.value, title, ...options(), nodes}, (key, value) =>
      ['target','thumb','hover_thumb','product_names','category_name','manufacturer_name'].includes(key) ? undefined : value
    )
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
  function graphic(item, fallback) {
    if (item.logo && item.thumb) {
      const img = document.createElement('img')
      img.src = item.thumb
      img.alt = ''
      return img
    }
    const glyph = document.createElement('i')
    glyph.className = 'fa-solid fa-' + (item.icon || fallback)
    glyph.setAttribute('aria-hidden', 'true')
    return glyph
  }
  function badge(item, lang) {
    const tag = document.createElement('span')
    tag.className = 'tree-badge'
    tag.dataset.tone = item.tone
    tag.textContent = item.badge[lang]
    return tag
  }

  // The preview uses the virtual device size, independently of the width of the drawer.
  const device = () => preview.querySelector('[data-device][aria-pressed="true"]')
  const deviceObserver = new MutationObserver(render)
  for (const control of preview.querySelectorAll('[data-device]')) {
    deviceObserver.observe(control, {attributes:true, attributeFilter:['aria-pressed']})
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
    const {mobile, display, columns, more} = options()
    const small = Number(device()?.dataset.width) < 1024
    const mode = small ? mobile || 'accordion' : display
    grid.dataset.treeView = mode
    grid.style.setProperty('--tree-columns', columns ? 'repeat(' + columns + ', minmax(0,1fr))' : 'repeat(auto-fit,minmax(min(200px,100%),1fr))')
    const visible = item => item.status && (!item.device || item.device === (small ? 'mobile' : 'desktop')) &&
      (item.labels[lang] || targetType(item) || !Object.values(item.labels).some(Boolean))
    const childrenOf = item => item.type === 'selection'
      ? (item.products || []).map(id => ({...empty('product'), id, target:item.product_names?.[id] || '#' + id}))
      : item.children.filter(visible)
    const roots = nodes.filter(visible)
    const make = (tag, parent, cls = '') => {
      const node = document.createElement(tag)
      node.className = cls
      if (tag === 'button') node.type = 'button'
      parent.append(node)
      return node
    }
    function line(item, parent, tag = 'div') {
      const label = make(tag, parent, 'tree-line')
      if (item.type === 'banner') label.classList.add('tree-banner')
      if (item.icon || item.thumb) label.append(graphic(item))
      if (item.hover_thumb) {
        label.classList.add('tree-swap')
        if (tag === 'div') label.tabIndex = 0
        const image = make('img', label, 'tree-hover-image')
        image.alt = ''
        image.src = item.hover_thumb
      }
      const copy = make('span', label)
      copy.append(item.labels[lang] || item.target || labels.empty)
      if (item.badge[lang]) copy.append(badge(item, lang))
      if (item.caption[lang]) make('small', copy).textContent = item.caption[lang]
      const note = conditionsOf(item)
      if (note.length) make('small', copy, 'tree-condition-note').textContent = note.join(' · ')
      return label
    }
    function branch(item, parent) {
      const children = childrenOf(item)
      const fold = children.length && (mode === 'accordion' || mode === 'vertical')
      const group = make(fold ? 'details' : 'section', parent, 'tree-branch')
      line(item, group, fold ? 'summary' : 'div')
      if (fold) group.open = !mobile && display === 'grid'
      for (const child of children) branch(child, group)
    }
    function levels(items, path) {
      grid.replaceChildren()
      if (path.length) {
        const back = make('button', grid, 'tree-line')
        back.textContent = '‹ ' + labels.back
        back.onclick = () => levels(path.at(-1), path.slice(0,-1))
      }
      for (const item of items) {
        const children = childrenOf(item)
        const row = line(item, grid, children.length ? 'button' : 'div')
        if (children.length) {
          make('span', row).textContent = '›'
          row.onclick = () => levels(children, [...path, items])
        }
      }
    }
    if (mode === 'levels') levels(roots, [])
    else if (mode !== 'horizontal') roots.forEach(item => branch(item, grid))
    else if (roots.length) {
      const nav = make('nav', grid, 'tree-nav')
      const panel = make('section', grid, 'tree-panel')
      const limit = more || roots.length
      const sections = new Map()
      function expand(button, items) {
        for (const trigger of nav.querySelectorAll('button')) trigger.setAttribute('aria-pressed', String(trigger === button))
        panel.replaceChildren()
        panel.hidden = !items.length
        items.forEach(item => branch(item, panel))
      }
      for (const item of roots.slice(0, limit)) {
        const children = childrenOf(item)
        const row = line(item, nav, children.length ? 'button' : 'div')
        if (children.length) {
          make('span', row).textContent = '⌄'
          sections.set(row, children)
        }
      }
      if (limit < roots.length) {
        const extra = make('button', nav, 'tree-line')
        extra.textContent = labels.more + ' ⌄'
        sections.set(extra, roots.slice(limit))
      }
      panel.hidden = true
      for (const [button, items] of sections) button.onclick = () => expand(button, items)
      if (sections.size) expand(...sections.entries().next().value)
    }
    preview.querySelector('[data-preview-screen]').hidden = !roots.length
    preview.querySelector('[data-preview-empty]').hidden = !!roots.length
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
        for (const key of ['labels', 'badge', 'caption']) {
          if (!item[key] || Array.isArray(item[key])) item[key] = {...item[key]}
        }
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
        pick.querySelector('i').replaceWith(graphic(item, icons[item.type]))
        pick.querySelector('strong').textContent = title(item)
        if (item.badge[language]) pick.querySelector('strong').after(badge(item, language))
        const count = item.type === 'selection' ? item.products?.length : item.children.length
        pick.querySelector('small').textContent = [labels[item.type], count, conditionsOf(item).length && labels.conditions].filter(Boolean).join(' · ')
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
    // Loading another node is not a change from the file manager.
    logoObserver.disconnect()
    inspector.hidden = !selected
    if (!selected) return
    el('caption').textContent = title(selected)
    el('node-type').value = selected.type
    for (const option of el('node-type').options) option.disabled = !!selected.children.length && leaf(option.value)
    el('node-status').checked = !!selected.status
    el('href').value = selected.href || ''
    el('link-field').hidden = !['link','banner'].includes(selected.type)
    el('target-hint').hidden = !targetType(selected)
    el('selection').hidden = selected.type !== 'selection'
    el('target-picker').hidden = !targetType(selected) && selected.type !== 'selection'
    el('banner-hint').hidden = selected.type !== 'banner'
    drawProducts()
    inspectConditions()
    el('target-label').textContent = labels[selected.type]
    el('generate').hidden = selected.type !== 'category' || !selected.id
    search.value = selected.target || ''
    for (const input of inputs) input.value = selected.labels[input.dataset.nodeLabel] || ''
    for (const {input, key, lang} of decorations) input.value = selected[key][lang] || ''
    tone.value = selected.tone || 'primary'
    icon.value = selected.icon || ''
    showIcon()
    for (const {file,thumb,clear,key,thumbKey} of pictures) {
      file.value = selected[key] || ''
      thumb.src = selected[thumbKey] || thumb.dataset.ocPlaceholder
      clear.disabled = !file.value
      logoObserver.observe(file, {attributes:true, attributeFilter:['value']})
      logoObserver.observe(thumb, {attributes:true, attributeFilter:['src']})
    }
    const {items,index,depth} = locate(selected)
    const blocked = {up:index===0, down:index===items.length-1, inside:!index || leaf(items[index-1].type) || depth+height(selected)>=4, out:!depth, add:depth>=3 || leaf(selected.type)}
    inspector.querySelectorAll('[data-operation]').forEach(b=>b.disabled=!!blocked[b.dataset.operation])
  }
  function move(item, target, mode) {
    if (!target || target === item || entries(item.children).some(e=>e.item===target)) return
    if (mode === 'inside' && leaf(target.type)) return message(labels.leaf)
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
    if (parent && leaf(parent.type)) return message(labels.leaf)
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
      if (mode==='inside' && leaf(target.type)) {target=null;return}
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
    if (selected.children.length && leaf(e.target.value)) {
      e.target.value=selected.type
      return message(labels.leaf)
    }
    selected.type=e.target.value
    delete selected.id;delete selected.href;delete selected.target
    delete selected.products;delete selected.product_names
    if (selected.type==='selection') selected.products=[]
    if (selected.type==='banner') el('node-appearance').open=true
    update(true)
    if (targetType(selected) || selected.type==='selection') search.focus()
  }
  el('node-status').onchange=e=>{selected.status=Number(e.target.checked);update(true)}
  for (const key of style) el('tree-' + key).onchange = () => update()
  for (const {input, key, lang} of decorations) input.oninput = () => {
    if (input.value) selected[key][lang] = input.value
    else delete selected[key][lang]
    if (key === 'badge') draw()
    update()
  }
  function showIcon() {
    el('node-icon-sample').className = 'fa-solid fa-' + (icon.value || 'minus')
  }
  icon.onchange = () => {
    selected.icon = icon.value
    showIcon()
    draw()
    update()
  }
  tone.onchange = () => {
    selected.tone = tone.value
    draw()
    update()
  }
  const logoObserver = new MutationObserver(() => {
    for (const {file,thumb,clear,key,thumbKey} of pictures) {
      selected[key] = file.value
      selected[thumbKey] = file.value ? thumb.getAttribute('src') : ''
      clear.disabled = !file.value
    }
    draw()
    update()
  })
  for (const {file,thumb,clear,picker} of pictures) {
    clear.onclick = () => {
      file.value = ''
      thumb.src = thumb.dataset.ocPlaceholder
      picker.focus()
    }
  }
  el('href').oninput=e=>{selected.href=e.target.value.trim();update()}
  for(const input of [name,...titles]) input.oninput=()=>update()
  for(const input of inputs) input.oninput=()=>{
    selected.labels[input.dataset.nodeLabel]=input.value
    el('caption').textContent=title(selected)
    draw();update()
  }
  function drawProducts(focusIndex, action) {
    const container = el('products')
    container.replaceChildren()
    const ids = selected.type === 'selection' ? selected.products : []
    search.disabled = selected.type === 'selection' && ids.length >= 8
    ids.forEach((id,index) => {
      const row = document.createElement('div')
      row.dataset.productId = id
      const name = document.createElement('span')
      name.textContent = (selected.product_names?.[id] || labels.unavailable) + ' · #' + id
      const actions = document.createElement('div')
      actions.className = 'btn-group'
      row.append(name, actions)
      container.append(row)
      for (const [key, icon] of Object.entries({up:'arrow-up', down:'arrow-down', remove:'trash-can'})) {
        const button = document.createElement('button')
        button.type = 'button'
        button.className = key === 'remove' ? 'btn btn-outline-danger' : 'btn btn-light'
        button.dataset.productAction = key
        button.title = key === 'remove' ? labels.del : labels[key]
        button.setAttribute('aria-label', button.title + ' · ' + name.textContent)
        button.innerHTML = '<i aria-hidden="true" class="fa-solid fa-' + icon + '"></i>'
        button.disabled = (key === 'up' && index === 0) || (key === 'down' && index === ids.length-1)
        actions.append(button)
        button.onclick = () => {
          const next = key === 'remove' ? index : index + (key === 'up' ? -1 : 1)
          ids.splice(index,1)
          if (key !== 'remove') ids.splice(next,0,id)
          drawProducts(Math.min(next,ids.length-1),key)
          draw()
          update()
        }
      }
    })
    if (action) {
      const row = container.children[focusIndex]
      const button = row?.querySelector('[data-product-action="' + action + '"]:enabled') || row?.querySelector('button:enabled')
      ;(button || search).focus()
    }
  }

  const conditionsSearch = conditions.map(scope => {
    const input = root.querySelector('[data-condition-search="' + scope + '"]')
    const output = root.querySelector('[data-condition-results="' + scope + '"]')
    const key = scope + '_id'
    const name = scope + '_name'
    let controller, pending
    function cancel() {
      controller?.abort()
      clearTimeout(pending)
      output.replaceChildren()
    }
    function inspectField() {
      cancel()
      input.value = selected[key] ? selected[name] || '#' + selected[key] : ''
    }
    async function find() {
      const item = selected
      controller = new AbortController()
      const {signal} = controller
      try {
        const items = await results(scope,input.value.trim(),signal)
        if (signal.aborted || selected !== item) return
        if (!items.length) output.textContent = labels.none
        for (const choice of items) {
          const button = document.createElement('button')
          button.type = 'button'
          button.className = 'list-group-item list-group-item-action'
          button.textContent = choice.name + ' · #' + choice.id
          button.onclick = () => {
            item[key] = Number(choice.id)
            item[name] = choice.name
            inspectField()
            updateConditions()
            input.focus()
          }
          output.append(button)
        }
      } catch { if (!signal.aborted) output.textContent = labels.error }
    }
    input.onfocus = () => { input.select(); if (!input.value) find() }
    input.oninput = () => {
      cancel()
      if (!input.value.trim()) {
        selected[key] = 0
        delete selected[name]
        updateConditions()
      } else pending = setTimeout(find,200)
    }
    input.onkeydown = event => {
      if (event.key === 'Escape') inspectField()
      if (['Enter','ArrowDown'].includes(event.key)) {
        event.preventDefault()
        output.querySelector('button')?.focus()
      }
    }
    output.addEventListener('mousedown', event => event.preventDefault())
    input.parentElement.parentElement.addEventListener('focusout', event => {
      if (selected && !event.currentTarget.contains(event.relatedTarget)) inspectField()
    })
    return inspectField
  })
  function countConditions() {
    const count = conditionsOf(selected).length
    el('condition-count').textContent = count ? '(' + count + ')' : ''
    el('conditions-reset').disabled = !count
  }
  function updateConditions() {
    countConditions()
    draw()
    update()
  }
  function inspectConditions() {
    for (const key of selectors) el('node-' + key).value = selected[key] || ''
    for (const reset of conditionsSearch) reset()
    countConditions()
  }
  for (const key of selectors) el('node-' + key).onchange = event => {
    selected[key] = event.target.value
    updateConditions()
  }
  el('conditions-reset').onclick = () => {
    for (const key of selectors) selected[key] = ''
    for (const key of conditions) {
      selected[key + '_id'] = 0
      delete selected[key + '_name']
    }
    inspectConditions()
    updateConditions()
    el('node-device').focus()
  }
  async function results(scope,q,signal,parent) {
    const url = new URL(root.dataset.searchUrl,document.baseURI)
    url.searchParams.set('scope',scope)
    url.searchParams.set('q',q)
    if (parent) url.searchParams.set('parent',parent)
    const response = await fetch(url,{signal})
    const {items} = await response.json()
    if (!Array.isArray(items)) throw new Error()
    return items
  }
  async function query(parent) {
    resetSearch()
    message()
    const item=selected
    request=new AbortController()
    const {signal}=request
    const selection = item.type === 'selection'
    try {
      const items=await results(selection ? 'product' : item.type,parent?'':search.value.trim(),signal,parent && item.id)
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
      for (const choice of items) {
        if (selection && item.products.includes(Number(choice.id))) continue
        const button=document.createElement('button')
        button.type='button'
        button.className='list-group-item list-group-item-action'
        button.textContent=choice.name+' · #'+choice.id
        button.onclick=()=>{
          if (selection) {
            const id = Number(choice.id)
            if (item.products.length >= 8 || item.products.includes(id)) return
            item.products.push(id)
            item.product_names = {...item.product_names, [id]:choice.name}
          } else {
            item.id=Number(choice.id)
            item.target=choice.name
          }
          update(true)
          if (selection && !search.disabled) search.focus()
        }
        el('targets').append(button)
      }
      if (!el('targets').childElementCount) el('targets').textContent=labels.none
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
