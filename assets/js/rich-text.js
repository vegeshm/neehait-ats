/* Neeha ATS v1.9.11: rich text fields (TinyMCE 7, self-hosted in assets/plugins/tinymce, GPL, no API key).
   ATS.Rich.attach(container)  turns <textarea data-rich> into editors (TinyMCE is loaded on first use)
   ATS.Rich.detach(container)  removes the editors inside a closed dialog
   ATS.Rich.save()             copies editor content back into the textareas (before FormData / preview)
   ATS.Rich.display(value)     safe HTML for details and previews; old plain-text values keep their line breaks
   ATS.Rich.text(value)        plain text (bullets as "• ") for copying
   The server cleans every value again before saving (includes/rich-text.php). */
(function ($) {
  'use strict';
  var ATS = window.ATS = window.ATS || {};
  var R = ATS.Rich = {};
  var esc = function (x) {
    return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  };

  /* ---------- allowlist (same rules as includes/rich-text.php) ---------- */
  var TAGS = {
    p: [], br: [], h2: [], h3: [], h4: [], h5: [], h6: [], strong: [], em: [], u: [], s: [], sub: [], sup: [], span: [], div: [],
    ul: [], ol: ['start', 'type', 'reversed'], li: [], blockquote: [], hr: [], pre: [], code: [], a: ['href', 'title'],
    table: ['border', 'cellpadding', 'cellspacing'], caption: [], colgroup: ['span'], col: ['span'], thead: [], tbody: [], tfoot: [], tr: [],
    th: ['colspan', 'rowspan', 'scope'], td: ['colspan', 'rowspan']
  };
  var RENAME = { b: 'strong', i: 'em', strike: 's', del: 's', ins: 'u', h1: 'h2', font: 'span', center: 'p' };
  var DROP = /^(script|style|iframe|frame|frameset|object|embed|applet|noscript|template|svg|math|form|input|button|select|option|textarea|img|video|audio|source|track|canvas|picture|head|title|meta|link|base|xml|map|area)$/;
  var CSS = {
    'text-align': /^(left|right|center|justify)$/, 'padding-left': /^\d{1,3}(\.\d+)?(px|pt|em|rem|%)$/, 'margin-left': /^\d{1,3}(\.\d+)?(px|pt|em|rem|%)$/,
    'text-decoration': /^(underline|line-through|none)$/, 'list-style-type': /^(disc|circle|square|decimal|lower-alpha|upper-alpha|lower-roman|upper-roman|lower-greek|none)$/,
    width: /^\d{1,4}(\.\d+)?(px|pt|em|%)$/, 'border-collapse': /^(collapse|separate)$/, 'vertical-align': /^(top|middle|bottom|baseline)$/,
    'font-weight': /^(bold|normal|700|600|400)$/, 'font-style': /^(italic|normal)$/
  };
  var HTML_RE = /<\s*\/?\s*(p|br|ul|ol|li|h[1-6]|table|tr|td|th|div|strong|b|em|i|u|span|blockquote|hr|a|pre)\b[^>]*>/i;

  R.isHtml = function (s) { return !!s && HTML_RE.test(String(s)); };

  function cleanCss(style) {
    var out = [];
    String(style || '').split(';').forEach(function (d) {
      var i = d.indexOf(':'); if (i < 0) return;
      var p = d.slice(0, i).trim().toLowerCase(), v = d.slice(i + 1).replace(/!important/i, '').trim().toLowerCase();
      if (CSS[p] && CSS[p].test(v)) out.push(p + ': ' + v);
    });
    return out.join('; ');
  }
  function cleanNode(src, doc) {
    var frag = doc.createDocumentFragment();
    Array.prototype.forEach.call(src.childNodes, function (n) {
      if (n.nodeType === 3) { frag.appendChild(doc.createTextNode(n.nodeValue)); return; }
      if (n.nodeType !== 1) return;
      var tag = n.nodeName.toLowerCase();
      if (DROP.test(tag) || tag.indexOf(':') !== -1 && /^(o|w|v|m):/.test(tag)) return;
      tag = RENAME[tag] || tag;
      if (!TAGS[tag]) { frag.appendChild(cleanNode(n, doc)); return; } // unknown: keep the content only
      var el = doc.createElement(tag);
      Array.prototype.forEach.call(n.attributes, function (a) {
        var name = a.name.toLowerCase(), v = String(a.value).trim();
        if (name === 'style') { var c = cleanCss(v); if (c) el.setAttribute('style', c); return; }
        if (TAGS[tag].indexOf(name) === -1) return;
        if (name === 'href' && !/^(https?:\/\/|mailto:|tel:)/i.test(v)) return;
        if (/^(colspan|rowspan|span|start|border|cellpadding|cellspacing)$/.test(name)) v = String(Math.max(0, Math.min(1000, parseInt(v, 10) || 0)));
        if (name === 'type' && !/^[1aAiI]$/.test(v)) return;
        el.setAttribute(name, v);
      });
      if (tag === 'a' && el.hasAttribute('href')) { el.setAttribute('target', '_blank'); el.setAttribute('rel', 'noopener noreferrer'); }
      el.appendChild(cleanNode(n, doc));
      if (tag === 'span' && !el.attributes.length) { frag.appendChild(cleanNode(n, doc)); return; }
      frag.appendChild(el);
    });
    return frag;
  }
  /** Allowlist sanitizer for display (the server already cleaned the saved value; this guards old or imported data). */
  R.sanitize = function (html) {
    var parsed = new DOMParser().parseFromString('<!doctype html><body>' + String(html || '').replace(/<!--[\s\S]*?-->/g, ''), 'text/html');
    var box = document.createElement('div');
    box.appendChild(cleanNode(parsed.body, document));
    return box.innerHTML;
  };
  /** HTML for a details view / preview. Plain text keeps its line breaks (white-space: pre-wrap). */
  R.display = function (v, extraClass) {
    var s = String(v == null ? '' : v).trim();
    if (!s) return '';
    return R.isHtml(s) ? '<div class="rich-text' + (extraClass ? ' ' + extraClass : '') + '">' + R.sanitize(s) + '</div>'
      : '<div class="rich-text plain' + (extraClass ? ' ' + extraClass : '') + '">' + esc(s) + '</div>';
  };
  /** Plain text: "• " bullets, "1. " numbers, table cells joined by " | ". */
  R.text = function (v) {
    var s = String(v == null ? '' : v);
    if (!R.isHtml(s)) return s.replace(/\r\n?/g, '\n').trim();
    var box = document.createElement('div');
    box.innerHTML = R.sanitize(s);
    var kids = function (n) { return Array.prototype.slice.call(n.children); };
    function conv(node, depth) {
      var out = '';
      Array.prototype.forEach.call(node.childNodes, function (n) {
        if (n.nodeType === 3) { out += n.nodeValue.replace(/\s+/g, ' '); return; }
        if (n.nodeType !== 1) return;
        var t = n.nodeName.toLowerCase();
        if (t === 'br') { out += '\n'; return; }
        if (t === 'ul' || t === 'ol') {
          var k = t === 'ol' ? (parseInt(n.getAttribute('start'), 10) || 1) : 0, pad = new Array(depth + 1).join('   ');
          out += '\n' + kids(n).map(function (li) {
            return pad + (t === 'ol' ? (k++) + '. ' : '• ') + conv(li, depth + 1).trim().replace(/\n{2,}/g, '\n');
          }).join('\n') + '\n';
          return;
        }
        if (t === 'table') {
          out += '\n' + Array.prototype.map.call(n.querySelectorAll('tr'), function (tr) {
            return kids(tr).map(function (td) { return conv(td, depth).replace(/\s+/g, ' ').trim(); }).join(' | ');
          }).join('\n') + '\n';
          return;
        }
        var block = /^(p|div|h[2-6]|blockquote|pre|hr|caption)$/.test(t);
        out += block ? '\n' + conv(n, depth) + '\n' : conv(n, depth);
      });
      return out;
    }
    return conv(box, 0).replace(/\u00a0/g, ' ').replace(/[ \t]+\n/g, '\n').replace(/\n[ \t]+(?=[^ \t•\d])/g, '\n')
      .replace(/\n{3,}/g, '\n\n').replace(/\n\n(?=[ \t]*(• |\d+\. ))/g, '\n').trim();
  };
  /** Old plain text -> editor HTML: paragraphs, line breaks, and "•", "-", "*" lines as real bullet lists. */
  R.toEditor = function (v) {
    var s = String(v == null ? '' : v);
    if (!s.trim() || R.isHtml(s)) return s;
    return s.replace(/\r\n?/g, '\n').trim().split(/\n{2,}/).map(function (block) {
      var html = '', list = null;
      block.split('\n').forEach(function (line) {
        var m = line.match(/^\s*(?:[•\-*–·▪●◦]|\d{1,2}[.)])\s+(.*)$/);
        if (m) {
          var type = /^\s*\d/.test(line) ? 'ol' : 'ul';
          if (list !== type) { if (list) html += '</' + list + '>'; html += '<' + type + '>'; list = type; }
          html += '<li>' + esc(m[1]) + '</li>';
        } else {
          if (list) { html += '</' + list + '>'; list = null; }
          html += (html && !/>$/.test(html) ? '<br>' : '') + esc(line);
        }
      });
      if (list) html += '</' + list + '>';
      // text runs outside lists become paragraphs
      return html.split(/(<[uo]l>[\s\S]*?<\/[uo]l>)/).map(function (part) {
        return !part ? '' : /^<[uo]l>/.test(part) ? part : '<p>' + part.replace(/^<br>|<br>$/g, '') + '</p>';
      }).join('');
    }).join('');
  };

  /* ---------- Word / Outlook paste ----------
     Word and Outlook do not put real lists on the clipboard: every bullet is a <p style="mso-list:l0 level2 lfo1">
     with the bullet character in a <span style="mso-list:Ignore">. The open-source TinyMCE no longer converts these,
     so they are turned into nested <ul>/<ol> here before TinyMCE cleans the paste. */
  var LIST_RE = /mso-list:\s*l(\d+)\s+level(\d+)/i;
  function markerType(m) {
    m = String(m || '').replace(/\u00a0/g, ' ').trim();
    if (/^\(?\d+[.)]?$/.test(m)) return ['ol', ''];
    if (/^\(?[ivxlcdm]+[.)]$/.test(m)) return ['ol', 'lower-roman'];
    if (/^\(?[IVXLCDM]+[.)]$/.test(m)) return ['ol', 'upper-roman'];
    if (/^\(?[a-z][.)]$/.test(m)) return ['ol', 'lower-alpha'];
    if (/^\(?[A-Z][.)]$/.test(m)) return ['ol', 'upper-alpha'];
    return ['ul', ''];
  }
  R.fromWord = function (html) {
    var doc = new DOMParser().parseFromString(String(html).replace(/<!\[if !supportLists\]>|<!\[endif\]>/gi, ''), 'text/html');
    var body = doc.body;
    $(body).find('style, meta, link, xml, title').remove();
    var items = Array.prototype.filter.call(body.querySelectorAll('p, li, h1, h2, h3, h4, h5, h6, div'), function (p) {
      return LIST_RE.test(p.getAttribute('style') || '') && !/mso-list:\s*ignore/i.test(p.getAttribute('style') || '');
    });
    var stack = [], lastEl = null, lastList = null;
    items.forEach(function (p) {
      var m = (p.getAttribute('style') || '').match(LIST_RE), listId = m[1], level = Math.max(1, Math.min(9, +m[2]));
      var markEl = p.querySelector('[style*="mso-list:Ignore"], [style*="mso-list: Ignore"], [style*="mso-list:ignore"]');
      var mark = markEl ? markEl.textContent : '';
      if (markEl) { var top = markEl; while (top.parentNode && top.parentNode !== p && top.parentNode.childNodes.length === 1) top = top.parentNode; top.parentNode.removeChild(top); }
      var t = markerType(mark);
      // a new group starts when this paragraph does not directly follow the previous list paragraph
      var prev = p.previousSibling;
      while (prev && prev.nodeType === 3 && !prev.nodeValue.trim()) prev = prev.previousSibling;
      if (!(prev && prev === lastEl)) stack = [];
      while (stack.length > level) stack.pop();
      if (stack.length === level && (stack[level - 1].tagName.toLowerCase() !== t[0] || (level === 1 && stack[0].getAttribute('data-wl') !== listId))) stack.pop();
      while (stack.length < level) {
        var list = doc.createElement(t[0]);
        if (t[1]) list.setAttribute('style', 'list-style-type: ' + t[1]);
        list.setAttribute('data-wl', listId);
        if (!stack.length) { p.parentNode.insertBefore(list, p); }
        else {
          var parentList = stack[stack.length - 1], lastLi = parentList.lastElementChild;
          if (!lastLi) { lastLi = doc.createElement('li'); parentList.appendChild(lastLi); }
          lastLi.appendChild(list);
        }
        stack.push(list);
      }
      var li = doc.createElement('li');
      while (p.firstChild) li.appendChild(p.firstChild);
      stack[stack.length - 1].appendChild(li);
      // keep the list's position for the next paragraph's "directly follows" check
      var anchor = doc.createComment('wl');
      p.parentNode.replaceChild(anchor, p);
      lastEl = anchor;
      lastList = stack[0];
      // the top-level list must sit where the anchor is, so following paragraphs stay in order
      if (lastList.nextSibling !== anchor && lastList.parentNode === anchor.parentNode) anchor.parentNode.insertBefore(lastList, anchor);
    });
    $(body).find('[data-wl]').removeAttr('data-wl');
    // comments used as anchors, Word's empty <o:p> and "MsoNormal" classes go
    var walker = doc.createTreeWalker(body, NodeFilter.SHOW_COMMENT), dead = [];
    while (walker.nextNode()) dead.push(walker.currentNode);
    dead.forEach(function (c) { c.parentNode.removeChild(c); });
    return body.innerHTML.replace(/<\/?o:p>/gi, '');
  };

  /* ---------- editors ---------- */
  var loading = null;
  R.load = function () {
    if (window.tinymce) return Promise.resolve(window.tinymce);
    if (!loading) {
      loading = new Promise(function (resolve, reject) {
        var s = document.createElement('script');
        s.src = ATS.url('assets/plugins/tinymce/tinymce.min.js') + '?v=7.9.3';
        s.onload = function () { resolve(window.tinymce); };
        s.onerror = function () { loading = null; reject(new Error('TinyMCE could not be loaded')); };
        document.head.appendChild(s);
      });
    }
    return loading;
  };
  var VALID = 'p[style],br,h2/h1[style],h3[style],h4[style],h5[style],h6[style],strong/b,em/i,u,s/strike,sub,sup,span[style],div[style],' +
    'ul[style],ol[start|type|reversed|style],li[style],blockquote[style],hr,pre,code,a[href|title|target|rel],' +
    'table[border|cellpadding|cellspacing|style],caption,colgroup[span],col[span|style],thead,tbody,tfoot,tr[style],th[colspan|rowspan|scope|style],td[colspan|rowspan|style]';
  var mobile = function () { return window.matchMedia && window.matchMedia('(max-width: 700px)').matches; };

  function initOne(el) {
    var dlg = el.closest('dialog');
    return window.tinymce.init({
      target: el,
      license_key: 'gpl',
      base_url: ATS.url('assets/plugins/tinymce'),
      suffix: '.min',
      promotion: false, branding: false, menubar: false, elementpath: false, statusbar: true, resize: true,
      height: Math.max(160, +el.getAttribute('data-height') || 240) - (mobile() ? 20 : 0), min_height: 150,
      plugins: 'lists advlist table fullscreen wordcount autolink link searchreplace',
      toolbar: 'undo redo | blocks | bold italic underline | bullist numlist outdent indent | alignleft aligncenter alignright alignjustify | ' +
        'table | link | pastetext removeformat | searchreplace fullscreen',
      toolbar_mode: 'sliding',
      mobile: { toolbar_mode: 'wrap', menubar: false }, // phones: every button visible on wrapped rows
      toolbar_sticky: false,
      block_formats: 'Paragraph=p; Heading=h2; Subheading=h3; Small heading=h4',
      advlist_bullet_styles: 'default,circle,square',
      advlist_number_styles: 'default,lower-alpha,upper-alpha,lower-roman,upper-roman',
      valid_elements: VALID,
      valid_styles: { '*': 'text-align,padding-left,margin-left,text-decoration,list-style-type,width,border-collapse,vertical-align,font-weight,font-style' },
      invalid_elements: 'script,style,iframe,object,embed,img,video,audio,form,input,button,svg,math',
      paste_data_images: false,
      paste_block_drop: true,
      paste_webkit_styles: 'text-align padding-left margin-left text-decoration font-weight font-style',
      paste_remove_styles_if_webkit: false,
      table_default_attributes: { border: '1' },
      table_default_styles: { 'border-collapse': 'collapse', width: '100%' },
      table_toolbar: 'tableprops tabledelete | tableinsertrowbefore tableinsertrowafter tabledeleterow | tableinsertcolbefore tableinsertcolafter tabledeletecol',
      table_appearance_options: false, table_advtab: false, table_cell_advtab: false, table_row_advtab: false,
      link_default_target: '_blank', link_assume_external_targets: 'https', link_title: false, target_list: false,
      convert_urls: false, entity_encoding: 'raw', browser_spellcheck: true, contextmenu: false,
      placeholder: el.getAttribute('placeholder') || '',
      content_style: 'body{font-family:"Segoe UI",Roboto,Helvetica,Arial,sans-serif;font-size:14px;line-height:1.55;color:#1c2940;margin:10px 12px}' +
        'h2{font-size:19px;margin:14px 0 6px}h3{font-size:16px;margin:12px 0 6px}h4{font-size:14px;margin:10px 0 4px}p{margin:0 0 8px}' +
        'ul,ol{margin:0 0 8px;padding-left:24px}li{margin:2px 0}table{border-collapse:collapse;margin:6px 0}td,th{border:1px solid #cfd8e3;padding:4px 8px;vertical-align:top}th{background:#f2f6fb}',
      paste_preprocess: function (ed, args) {
        if (/mso-list|urn:schemas-microsoft-com|class="?Mso/i.test(args.content)) args.content = R.fromWord(args.content);
      },
      setup: function (ed) {
        ed.on('change input undo redo SetContent', function () { ed.save(); });
        ed.on('init', function () {
          // <dialog> is in the browser's top layer: menus and pop-ups must live inside it to be visible and clickable
          if (dlg) $('body > .tox-tinymce-aux').appendTo(dlg);
          $(el).closest('[data-field]').removeClass('rich-loading');
        });
      }
    });
  }
  /** Turns every <textarea data-rich> inside container into an editor. Falls back to the plain textarea if loading fails. */
  R.attach = function (container) {
    var els = $(container).find('textarea[data-rich]').toArray();
    if (!els.length) return Promise.resolve();
    $(els).closest('[data-field]').addClass('rich-loading');
    return R.load().then(function () {
      return Promise.all(els.map(initOne));
    }).catch(function () {
      $(els).closest('[data-field]').removeClass('rich-loading');
      if (ATS.toast) ATS.toast('The formatting editor could not be loaded, so plain text boxes are shown. Check that assets/plugins/tinymce was uploaded.', 'warn');
    });
  };
  /** Removes the editors inside container (e.g. a dialog that was closed or re-filled). */
  R.detach = function (container) {
    if (!window.tinymce) return;
    var root = $(container)[0];
    window.tinymce.get().slice().forEach(function (ed) {
      var t = ed.getElement && ed.getElement();
      if (!root || (t && root.contains(t)) || !document.body.contains(t)) {
        if (ed.plugins && ed.plugins.fullscreen && ed.plugins.fullscreen.isFullscreen()) ed.execCommand('mceFullScreen');
        ed.remove();
      }
    });
    $(root).find('.tox-tinymce-aux').remove();
  };
  // Esc inside an editor (closing a menu, a table dialog or full screen) must not close the whole form and lose the typing
  document.addEventListener('cancel', function (e) {
    var dlg = e.target;
    if (!dlg || dlg.tagName !== 'DIALOG' || !window.tinymce || !dlg.querySelector('.tox-tinymce')) return;
    var a = document.activeElement;
    var busy = dlg.querySelector('.tox-menu, .tox-pop, .tox-dialog, .tox-collection') || dlg.querySelector('.tox-fullscreen') ||
      (a && (a.closest && a.closest('.tox') || a.tagName === 'IFRAME'));
    if (busy) {
      e.preventDefault();
      window.tinymce.get().forEach(function (ed) {
        if (ed.plugins && ed.plugins.fullscreen && ed.plugins.fullscreen.isFullscreen()) ed.execCommand('mceFullScreen');
      });
    }
  }, true);
  R.save = function () { if (window.tinymce) window.tinymce.triggerSave(); };
  /** Focuses the editor of a field (used when the server reports an error on it). */
  R.focus = function (name) {
    if (!window.tinymce) return false;
    var ed = window.tinymce.get().filter(function (e) { var t = e.getElement(); return t && t.name === name; })[0];
    if (ed) { ed.focus(); return true; }
    return false;
  };

  /** Copies formatted HTML (with a plain-text fallback), e.g. the job post, so Word, Outlook, Gmail and LinkedIn keep the bullets. */
  R.copy = function (html, text) {
    if (window.ClipboardItem && navigator.clipboard && navigator.clipboard.write && window.isSecureContext) {
      return navigator.clipboard.write([new ClipboardItem({
        'text/html': new Blob([html], { type: 'text/html' }),
        'text/plain': new Blob([text], { type: 'text/plain' })
      })]).catch(function () { return navigator.clipboard.writeText(text); });
    }
    return new Promise(function (resolve, reject) {
      // Older browsers / http: select a hidden formatted copy and use the copy command
      var box = document.createElement('div');
      box.innerHTML = html; box.setAttribute('contenteditable', 'true');
      box.style.cssText = 'position:fixed;left:-9999px;top:0;opacity:0';
      (document.querySelector('dialog[open]') || document.body).appendChild(box);
      var range = document.createRange(); range.selectNodeContents(box);
      var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(range);
      try { document.execCommand('copy') ? resolve() : reject(); } catch (e) { reject(e); } finally { sel.removeAllRanges(); box.remove(); }
    });
  };
})(jQuery);
