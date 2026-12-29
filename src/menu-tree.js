// The same native disclosures serve the header drawer and layout positions.
export function initMenuTrees(body, phone, signal) {
  for (const tree of body.querySelectorAll('.ocn-tree')) {
    const list = tree.querySelector('.ocn-tree-root')
    const catalog = tree.querySelector('.ocn-tree-catalog')
    const more = list.querySelector(':scope > .ocn-tree-more')
    const overflow = more?.querySelector('ul')
    const roots = [...list.children].filter(item => item !== more)
    const max = Number(tree.dataset.more) || roots.length
    const drawer = tree.closest('dialog')
    const layout = drawer?.dataset.phoneLayout
    if (layout && layout !== 'inherit') tree.dataset.mobile = layout === 'tiles' ? 'levels' : layout
    const separate = tree.closest('[data-separate-menu]')
    const phoneOnly = Boolean(tree.closest('[data-phone-only]'))
    const isRow = () => more && !phone.matches
    const byLevel = () => phone.matches && tree.dataset.mobile === 'levels'
    const visible = el => el.getClientRects().length
    const rootBranches = () => list.querySelectorAll(':scope > li > details')
    function close(branch) {
      branch.open = false
      branch.querySelectorAll('details[open]').forEach(child => { child.open = false })
    }
    function dismiss() {
      if (phone.matches) return
      if (catalog) close(catalog)
      if (more) rootBranches().forEach(close)
    }
    // Measure the actual translated labels, including icons and badges. Move
    // existing links into More so each target occurs only once in this tree.
    function fit() {
      if (!more || signal.aborted) return
      const focus = document.activeElement
      const wasInside = list.contains(focus)
      // Keep the initial order even when hidden items occur between overflow links.
      if (overflow.childElementCount) more.before(...roots)
      more.hidden = true
      if (isRow() && list.clientWidth) {
        const items = roots.filter(visible)
        const gap = parseFloat(getComputedStyle(list).columnGap) || 0
        const widths = items.map(item => item.getBoundingClientRect().width)
        let used = widths.reduce((sum, width) => sum + width + gap, -gap)
        if (used > list.clientWidth || items.length > max) {
          more.hidden = false
          const space = list.clientWidth - more.getBoundingClientRect().width
          let n = items.length
          while (n && (n > max || used + gap > space)) used -= widths[--n] + gap
          overflow.append(...items.slice(n))
        }
      }
      if (more.hidden) more.firstElementChild.open = false
      if (wasInside && !visible(focus)) {
        const next = more.hidden ? [...list.querySelectorAll('summary,a')].find(visible) : more.querySelector('summary')
        next?.focus({preventScroll:true})
      } else if (wasInside && focus !== document.activeElement) focus.focus({preventScroll:true})
    }
    function reset() {
      tree.toggleAttribute('data-levels', byLevel())
      const device = phone.matches ? 'mobile' : 'desktop'
      tree.hidden = !roots.some(item => !item.dataset.treeDevice || item.dataset.treeDevice === device)
      if (drawer && (!separate || phoneOnly === phone.matches)) {
        const trigger = body.querySelector('#ocn-tabbar [aria-controls="navbar-menu"]')
        if (trigger) trigger.hidden = tree.hidden
        const bar = body.querySelector('.ocn-menu-sticky')
        if (bar) bar.hidden = tree.hidden
      }
      if (catalog) catalog.open = phone.matches
      fit()
      const expand = tree.dataset.layout === 'grid' && (!phone.matches || tree.dataset.mobile === 'auto')
      rootBranches().forEach(branch => {
        close(branch)
        branch.open = expand && (!branch.parentElement.dataset.treeDevice || branch.parentElement.dataset.treeDevice === device)
      })
    }
    reset()
    phone.addEventListener('change', reset, {signal})
    drawer?.addEventListener('hidden.bs.drawer', reset, {signal})
    if (more) {
      let lastWidth
      const resize = new ResizeObserver(([entry]) => {
        if (lastWidth !== entry.contentRect.width) {
          lastWidth = entry.contentRect.width
          fit()
        }
      })
      resize.observe(list)
      signal.addEventListener('abort', () => resize.disconnect(), {once:true})
      document.fonts.ready.then(fit)
      document.fonts.addEventListener('loadingdone', fit, {signal})
    }
    function back(branch) {
      close(branch)
      branch.querySelector('summary').focus()
    }
    tree.addEventListener('click', event => {
      const backButton = event.target.closest('.ocn-tree-back')
      if (backButton) return back(backButton.closest('details'))
      const summary = event.target.closest('summary')
      if (!summary) return
      const branch = summary.parentElement
      if (branch === catalog || branch.open) return
      const siblings = branch.closest('ul')
      if ((phone.matches && (tree.dataset.mobile !== 'auto' || tree.dataset.layout !== 'grid')) || (siblings === list && (isRow() || catalog))) {
        for (const other of siblings.querySelectorAll(':scope > li > details[open]')) {
          if (other !== branch) close(other)
        }
      }
      if (isRow() && siblings === list && branch !== more.firstElementChild) {
        for (const column of branch.querySelectorAll(':scope > .ocn-tree-panel > ul > li > details')) {
          const only = column.parentElement.dataset.treeDevice
          if (only !== 'mobile') column.open = true
        }
      }
      if (byLevel()) {
        event.preventDefault()
        branch.open = true
        branch.querySelector('.ocn-tree-back').focus()
      }
    }, {signal})
    // Fetch the alternate image on first interaction only. Keep the original
    // visible while decoding, including if the alternate file is missing.
    for (const image of tree.querySelectorAll('img[data-tree-hover]')) {
      const link = image.parentElement
      const original = image.getAttribute('src')
      let alternate, hovered = false, focused = false
      const sync = () => {
        if (!alternate && (hovered || focused)) {
          alternate = new Image()
          alternate.onload = sync
          alternate.src = image.dataset.treeHover
        }
        const next = (hovered || focused) && alternate?.complete && alternate.naturalWidth ? image.dataset.treeHover : original
        if (!signal.aborted && image.getAttribute('src') !== next) image.src = next
      }
      link.addEventListener('pointerenter', event => { hovered = event.pointerType !== 'touch'; sync() }, {signal})
      link.addEventListener('pointerleave', () => { hovered = false; sync() }, {signal})
      link.addEventListener('focus', () => { focused = true; sync() }, {signal})
      link.addEventListener('blur', () => { focused = false; sync() }, {signal})
    }
    tree.addEventListener('keydown', event => {
      if (event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey) return
      const key = event.key
      const branch = event.target.closest('details[open]')
      if (key === 'Escape' || (byLevel() && key === 'ArrowLeft')) {
        if (!branch || (phone.matches && branch === catalog)) return
        event.preventDefault()
        event.stopPropagation()
        back(branch)
        return
      }
      if (!['ArrowDown','ArrowUp','ArrowRight','ArrowLeft','Home','End'].includes(key)) return
      const row = event.target.closest('ul')
      const summary = event.target.closest('summary')
      const top = row === list && isRow()
      const down = key === 'ArrowDown'
      const up = key === 'ArrowUp'
      if (summary && ((top && (down || up)) || key === 'ArrowRight' && !top || !row && down)) {
        event.preventDefault()
        if (!summary.parentElement.open) summary.click()
        if (byLevel()) return
        const choices = [...summary.parentElement.querySelectorAll('a,summary')].filter(el => el !== summary && visible(el))
        choices.at(up ? -1 : 0)?.focus()
        return
      }
      if (!row || (!top && !(up || down || key === 'Home' || key === 'End'))) return
      const peers = [...row.querySelectorAll(':scope > li > a,:scope > li > details > summary')].filter(visible)
      const index = peers.indexOf(event.target)
      if (index < 0) return
      event.preventDefault()
      const delta = up || key === 'ArrowLeft' ? -1 : 1
      const next = key === 'Home' ? 0 : key === 'End' ? -1 : (index + delta + peers.length) % peers.length
      if (top) dismiss()
      peers.at(next)?.focus()
    }, {signal})
    if (more || catalog) {
      const outside = event => { if (!tree.contains(event.target)) dismiss() }
      document.addEventListener('pointerdown', outside, {signal})
      document.addEventListener('focusin', outside, {signal})
    }
  }
}
