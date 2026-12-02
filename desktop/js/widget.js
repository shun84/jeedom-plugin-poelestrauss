/* Widget Poêle Strauss : état, température, consigne, puissance, mode, ECO, verrouillage, marche/arrêt */
if (typeof window.poelestraussStove !== 'object') {
  window.poelestraussStove = (function () {
    var ON = '#E8822A'
    var OFF = '#7F8C8D'
    var RED = '#E74C3C'
    var BLUE = '#3498DB'
    var GREEN = '#27AE60'
    var CONFIRM = 5000
    var DEBOUNCE = 1500
    var STYLE = [
      // Version mobile : le thème jQuery Mobile ne doit pas restyler les boutons
      '.tls button,.tls select{text-transform:none;text-shadow:none;box-shadow:none;margin:0;min-height:0;font-family:inherit;letter-spacing:normal;box-sizing:border-box}',
      '.tls{width:100%;padding:4px 8px 8px;box-sizing:border-box;text-align:left}',
      '.tls-top{display:flex;align-items:center;gap:10px}',
      '.tls-icon{flex:none;width:46px;height:46px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.35em}',
      '.tls-info{flex:1;min-width:0}',
      '.tls-state{font-size:.95em}',
      '.tls-badges{margin-top:2px}',
      '.tls-badge{display:inline-block;font-size:.72em;padding:1px 7px;border-radius:10px;margin:2px 4px 0 0;background:rgba(128,128,128,.22)}',
      '.tls-temp{display:flex;align-items:center;justify-content:space-between;margin-top:10px}',
      '.tls-now{font-size:2.2em;font-weight:300;line-height:1}',
      '.tls-now small{font-size:.45em;margin-left:2px}',
      '.tls-set{text-align:center}',
      '.tls-set-label{font-size:.72em;opacity:.8}',
      '.tls-set-row{display:flex;align-items:center;justify-content:center;gap:6px;margin-top:2px}',
      '.tls-set-value{font-size:1.25em;min-width:52px;text-align:center}',
      '.tls button{border:0;border-radius:8px;cursor:pointer;color:inherit;background:rgba(128,128,128,.18);font-size:.85em}',
      '.tls button:hover{background:rgba(128,128,128,.32)}',
      '.tls button[disabled]{opacity:.45;cursor:default}',
      '.tls .tls-round{width:30px;height:30px;border-radius:50%;font-size:1em}',
      '.tls-label{font-size:.72em;opacity:.8;margin-top:10px;margin-bottom:3px}',
      '.tls-levels{display:flex;gap:4px}',
      '.tls-levels button{flex:1;padding:6px 0}',
      '.tls .tls-on{background:' + ON + ';color:#fff}',
      '.tls-row{display:flex;gap:6px;margin-top:8px}',
      '.tls-row button{flex:1;padding:7px 4px}',
      '.tls select{width:100%;margin-top:8px;padding:6px;border-radius:8px;border:1px solid rgba(128,128,128,.45);background:transparent;color:inherit;font-size:.85em}',
      '.tls select option{color:#000}',
      '.tls .tls-power{width:100%;margin-top:10px;padding:8px 4px}',
      '.tls .tls-confirm{background:' + RED + ';color:#fff}',
      '.tls-msg{margin-top:6px;min-height:1.1em;font-size:.78em;overflow-wrap:anywhere}',
      '.tls-msg.tls-err{color:' + RED + '}',
      '.tls-alert{display:inline-block;margin-bottom:6px;font-size:.78em;padding:1px 7px;border-radius:10px;background:' + RED + ';color:#fff}',
      '.tls-off{opacity:.5}',
      '.tls-dim{opacity:.45}',
      '.tls-hint{font-size:.9em;opacity:.75}'
    ].join('')
    var widgets = {}
    var index = {}

    function css() {
      if (document.getElementById('poelestraussStoveStyle')) return
      var style = document.createElement('style')
      style.id = 'poelestraussStoveStyle'
      style.textContent = STYLE
      document.head.appendChild(style)
    }

    function esc(text) {
      var node = document.createElement('span')
      node.textContent = text === null || text === undefined ? '' : String(text)
      return node.innerHTML
    }

    function num(w, key) {
      var cmd = w.data.info[key]
      var n = cmd ? parseFloat(cmd.value) : NaN
      return isNaN(n) ? null : n
    }

    function text(w, key) {
      var cmd = w.data.info[key]
      return cmd && cmd.value !== null && cmd.value !== undefined ? String(cmd.value) : ''
    }

    /* Valeur historisée cliquable : graphique sur PC, menu Historique sur mobile */
    function hist(w, key, html) {
      var cmd = w.data.info[key]
      if (!cmd || !cmd.history) return html
      return '<span class="history cursor' + (w.data.mobile ? ' cmd' : '') + '" data-type="info" data-cmd_id="' + cmd.id + '" title="Historique">' + html + '</span>'
    }

    function can(w, action) {
      return !!(w.data.actions && w.data.actions[action])
    }

    function render(w) {
      var on = num(w, 'power') === 1
      var offline = num(w, 'online') === 0
      var busy = !!w.pending || offline
      var target = w.target !== null ? w.target : num(w, 'target')
      var level = num(w, 'level')
      var html = ''
      if (offline) html += '<span class="tls-alert"><i class="fas fa-unlink"></i> Injoignable, dernières valeurs connues</span>'
      html += '<div' + (offline ? ' class="tls-off"' : '') + '>'
      html += '<div class="tls-top"><div class="tls-icon" style="background:' + (on ? ON : OFF) + '"><i class="fas fa-fire"></i></div><div class="tls-info">'
        + '<div class="tls-state">' + hist(w, 'power', on ? 'En marche' : 'Arrêté') + '</div><div class="tls-badges">'
      if (text(w, 'mode') !== '') html += '<span class="tls-badge">' + esc(text(w, 'mode')) + '</span>'
      if (num(w, 'eco') === 1) html += '<span class="tls-badge" style="background:' + GREEN + ';color:#fff">ECO</span>'
      if (num(w, 'lock') === 1) html += '<span class="tls-badge"><i class="fas fa-lock"></i> Verrouillé</span>'
      html += '</div></div></div>'
      var temp = num(w, 'temperature')
      // La consigne sert en mode Temp, la puissance en mode Manuel : la partie inutile dans le mode actuel est estompée
      var mode = text(w, 'mode')
      html += '<div class="tls-temp"><div class="tls-now">' + hist(w, 'temperature', (temp === null ? '--' : Math.round(temp)) + '<small>°C</small>') + '</div>'
        + '<div class="tls-set' + (mode == 'Manuel' ? ' tls-dim' : '') + '"><div class="tls-set-label">Consigne <span class="tls-hint">(mode Temp)</span></div><div class="tls-set-row">'
      if (can(w, 'set_target')) html += '<button data-role="none" type="button" class="tls-round" data-tls="down"' + (busy || target === null || target <= w.data.min ? ' disabled' : '') + '>−</button>'
      html += '<span class="tls-set-value"' + (w.target !== null ? ' style="color:' + BLUE + '"' : '') + '>' + hist(w, 'target', (target === null ? '--' : target) + ' °C') + '</span>'
      if (can(w, 'set_target')) html += '<button data-role="none" type="button" class="tls-round" data-tls="up"' + (busy || target === null || target >= w.data.max ? ' disabled' : '') + '>+</button>'
      html += '</div></div></div>'
      html += '<div' + (mode == 'Temp' ? ' class="tls-dim"' : '') + '><div class="tls-label">Puissance <span class="tls-hint">(mode Manuel)</span>' + (can(w, 'set_level') ? '' : ' : ' + (level === null ? '--' : 'P' + level)) + '</div>'
      if (can(w, 'set_level')) {
        html += '<div class="tls-levels">'
        for (var p = 1; p <= 5; p++) {
          html += '<button data-role="none" type="button" data-tls="level" data-value="' + p + '"' + (level === p ? ' class="tls-on"' : '') + (busy ? ' disabled' : '') + '>P' + p + '</button>'
        }
        html += '</div>'
      }
      html += '</div>'
      if (can(w, 'eco_on') || can(w, 'lock_on')) {
        html += '<div class="tls-row">'
        if (can(w, 'eco_on')) html += '<button data-role="none" type="button" data-tls="eco"' + (num(w, 'eco') === 1 ? ' class="tls-on"' : '') + (busy ? ' disabled' : '') + '><i class="fas fa-leaf"></i> ECO</button>'
        if (can(w, 'lock_on')) html += '<button data-role="none" type="button" data-tls="lock"' + (num(w, 'lock') === 1 ? ' class="tls-on"' : '') + (busy ? ' disabled' : '') + '><i class="fas fa-lock"></i> Verrou</button>'
        html += '</div>'
      }
      if (can(w, 'set_mode')) {
        html += '<select data-role="none" data-tls="mode"' + (busy ? ' disabled' : '') + '><option value="">Mode…</option>'
        w.data.modes.forEach(function (mode) {
          html += '<option value="' + esc(mode.code) + '"' + (mode.label === text(w, 'mode') ? ' selected' : '') + '>' + esc(mode.label) + '</option>'
        })
        html += '</select>'
      }
      if (can(w, 'power_on') && can(w, 'power_off')) {
        var label = on ? 'Éteindre' : 'Allumer'
        if (w.confirm) label = on ? 'Confirmer l\'arrêt' : 'Confirmer l\'allumage'
        html += '<button data-role="none" type="button" class="tls-power' + (w.confirm ? ' tls-confirm' : '') + '" data-tls="power"' + (busy ? ' disabled' : '') + '><i class="fas fa-power-off"></i> ' + (w.pending == 'power' ? 'Envoi…' : label) + '</button>'
      }
      html += '<div class="tls-msg' + (w.error ? ' tls-err' : '') + '">' + esc(w.message) + '</div></div>'
      w.root.innerHTML = html
    }

    function send(w, action, options, label) {
      w.pending = action == 'power_on' || action == 'power_off' ? 'power' : action
      w.message = 'Envoi…'
      w.error = false
      render(w)
      var params = {
        id: w.data.actions[action],
        notify: false,
        error: function (error) {
          w.pending = null
          w.target = null
          w.message = error && error.message ? String(error.message) : 'Ordre en échec'
          w.error = true
          render(w)
        },
        success: function () {
          w.pending = null
          w.target = null
          w.message = label + ' : fait'
          render(w)
        }
      }
      if (options) params.value = options
      jeedom.cmd.execute(params)
    }

    function onClick(w, el) {
      var what = el.getAttribute('data-tls')
      if (w.pending) return
      if (what == 'up' || what == 'down') {
        var base = w.target !== null ? w.target : num(w, 'target')
        if (base === null) return
        // Plusieurs appuis rapides : un seul ordre, avec la valeur finale
        w.target = Math.max(w.data.min, Math.min(w.data.max, base + (what == 'up' ? 1 : -1)))
        w.message = 'Consigne ' + w.target + ' °C dans un instant…'
        w.error = false
        clearTimeout(w.debounce)
        w.debounce = setTimeout(function () {
          send(w, 'set_target', { slider: w.target }, 'Consigne ' + w.target + ' °C')
        }, DEBOUNCE)
        return render(w)
      }
      if (what == 'level') return send(w, 'set_level', { select: el.getAttribute('data-value') }, 'Puissance P' + el.getAttribute('data-value'))
      if (what == 'eco') return send(w, num(w, 'eco') === 1 ? 'eco_off' : 'eco_on', null, num(w, 'eco') === 1 ? 'ECO arrêté' : 'ECO activé')
      if (what == 'lock') return send(w, num(w, 'lock') === 1 ? 'lock_off' : 'lock_on', null, num(w, 'lock') === 1 ? 'Déverrouillé' : 'Verrouillé')
      if (what == 'power') {
        // Double appui, puis la confirmation de Jeedom
        if (!w.confirm) {
          w.confirm = true
          clearTimeout(w.confirmTimer)
          w.confirmTimer = setTimeout(function () {
            w.confirm = false
            render(w)
          }, CONFIRM)
          return render(w)
        }
        w.confirm = false
        clearTimeout(w.confirmTimer)
        var on = num(w, 'power') === 1
        return send(w, on ? 'power_off' : 'power_on', null, on ? 'Arrêt demandé' : 'Allumage demandé')
      }
    }

    function onUpdate(_options) {
      (index[_options.cmd_id] || []).forEach(function (ref) {
        var w = widgets[ref[0]]
        if (!w || !document.body.contains(w.root)) {
          delete widgets[ref[0]]
          return
        }
        w.data.info[ref[1]].value = _options.value
        clearTimeout(w.timer)
        w.timer = setTimeout(function () { render(w) }, 50)
      })
    }

    function init(_id, _data) {
      css()
      var root = document.getElementById(_id)
      if (!root) return
      var w = { id: _id, root: root, data: _data, timer: null, target: null, debounce: null, pending: null, confirm: false, confirmTimer: null, message: '', error: false }
      widgets[_id] = w
      root.addEventListener('click', function (event) {
        var el = event.target.closest('button[data-tls]')
        if (!el || el.disabled) return
        event.stopPropagation()
        onClick(w, el)
      })
      root.addEventListener('change', function (event) {
        var el = event.target.closest('select[data-tls=mode]')
        if (!el || el.value === '' || w.pending) return
        var option = el.options[el.selectedIndex]
        send(w, 'set_mode', { select: el.value }, 'Mode ' + option.textContent)
      })
      Object.keys(_data.info).forEach(function (key) {
        var cmdId = _data.info[key].id
        index[cmdId] = (index[cmdId] || []).filter(function (ref) { return widgets[ref[0]] })
        index[cmdId].push([_id, key])
        if (window.jeedom && jeedom.cmd && jeedom.cmd.addUpdateFunction) jeedom.cmd.addUpdateFunction(cmdId, onUpdate)
      })
      render(w)
    }

    return { init: init }
  })()
}
