(function (window, $) {
  'use strict';

  window.initEsignatureDesigner = function (cfg) {
    var pdfjsLib = window.pdfjsLib;
    pdfjsLib.GlobalWorkerOptions.workerSrc = cfg.workerSrc;

    var container = document.getElementById('esign-pages-container');
    var fields = Array.isArray(cfg.initialFields) ? cfg.initialFields.slice() : [];
    var activeTool = 'signature';
    var selectedFieldIdx = -1;
    var signerMap = {};
    (cfg.signers || []).forEach(function (s, idx) {
      signerMap[String(s.id)] = {
        id: s.id,
        name: s.name || s.role || ('Signer ' + (idx + 1)),
        color: cfg.colors[idx % cfg.colors.length]
      };
    });

    var $signerSelect = $('#esign-active-signer');
    var $reqCheck = $('#esign-field-required');
    var $labelInput = $('#esign-field-label');
    var $propsPanel = $('#esign-selected-props');
    var $rasterStatus = $('#esign-raster-status');

    function defaultSize(type) {
      switch (type) {
        case 'signature': return { w: 22, h: 7 };
        case 'initials':  return { w: 12, h: 6 };
        case 'checkbox':  return { w: 4, h: 3.5 };
        case 'date':      return { w: 16, h: 4 };
        default:          return { w: 22, h: 4.5 };
      }
    }

    function labelForType(type) {
      var names = {
        signature: 'Signature',
        initials: 'Initials',
        date: 'Date (Auto)',
        name: 'Full Name',
        text: 'Text',
        checkbox: 'Check'
      };
      return names[type] || type;
    }

    $('.esign-palette-btn').on('click', function () {
      $('.esign-palette-btn').removeClass('active');
      $(this).addClass('active');
      activeTool = $(this).data('type');
    });

    function syncHiddenInput() {
      $('#esign-fields-json').val(JSON.stringify(fields));
      $('#esign-field-count').text(fields.length);
    }

    function renderSelectedProps() {
      if (selectedFieldIdx < 0 || !fields[selectedFieldIdx]) {
        $propsPanel.hide();
        return;
      }
      var f = fields[selectedFieldIdx];
      $propsPanel.show();
      $reqCheck.prop('checked', !!Number(f.required));
      $labelInput.val(f.label || '');
    }

    $reqCheck.on('change', function () {
      if (selectedFieldIdx >= 0 && fields[selectedFieldIdx]) {
        fields[selectedFieldIdx].required = $(this).is(':checked') ? 1 : 0;
        renderAllFields();
      }
    });

    $labelInput.on('input', function () {
      if (selectedFieldIdx >= 0 && fields[selectedFieldIdx]) {
        fields[selectedFieldIdx].label = $(this).val();
        renderAllFields();
      }
    });

    function renderAllFields() {
      $('.esign-field-box').remove();
      fields.forEach(function (f, idx) {
        var $page = $('.esign-page-wrap[data-page="' + f.page_number + '"]');
        if (!$page.length) return;

        var key = String(f.signer_id !== undefined ? f.signer_id : f.slot);
        var sInfo = signerMap[key] || { name: 'Signer', color: '#2563eb' };
        var box = document.createElement('div');
        box.className = 'esign-field-box' + (idx === selectedFieldIdx ? ' selected' : '');
        box.style.left = f.x_pct + '%';
        box.style.top = f.y_pct + '%';
        box.style.width = f.w_pct + '%';
        box.style.height = f.h_pct + '%';
        box.style.borderColor = sInfo.color;
        box.style.background = sInfo.color + '24';
        box.dataset.idx = idx;

        var titleText = (f.label ? f.label : labelForType(f.field_type)) + (Number(f.required) ? ' *' : '');
        var span = document.createElement('span');
        span.textContent = titleText + ' (' + sInfo.name + ')';
        span.style.pointerEvents = 'none';
        box.appendChild(span);

        var rm = document.createElement('span');
        rm.className = 'esign-field-remove';
        rm.innerHTML = '&times;';
        rm.title = 'Remove';
        rm.addEventListener('click', function (ev) {
          ev.stopPropagation();
          fields.splice(idx, 1);
          selectedFieldIdx = -1;
          renderAllFields();
          renderSelectedProps();
        });
        box.appendChild(rm);

        var handle = document.createElement('span');
        handle.className = 'esign-resize-handle';
        box.appendChild(handle);

        attachDragAndResize(box, handle, idx, $page[0]);
        $page.append(box);
      });
      syncHiddenInput();
    }

    function attachDragAndResize(box, handle, idx, pageEl) {
      box.addEventListener('mousedown', function (e) {
        if (e.target.classList.contains('esign-field-remove')) return;
        e.stopPropagation();
        selectedFieldIdx = idx;
        renderSelectedProps();
        $('.esign-field-box').removeClass('selected');
        box.classList.add('selected');

        var isResize = e.target === handle;
        var rect = pageEl.getBoundingClientRect();
        var startX = e.clientX;
        var startY = e.clientY;
        var orig = Object.assign({}, fields[idx]);

        function onMove(ev) {
          var dxPct = ((ev.clientX - startX) / rect.width) * 100;
          var dyPct = ((ev.clientY - startY) / rect.height) * 100;
          if (isResize) {
            fields[idx].w_pct = Math.max(3, Math.min(100 - orig.x_pct, +(orig.w_pct + dxPct).toFixed(3)));
            fields[idx].h_pct = Math.max(2, Math.min(100 - orig.y_pct, +(orig.h_pct + dyPct).toFixed(3)));
            box.style.width = fields[idx].w_pct + '%';
            box.style.height = fields[idx].h_pct + '%';
          } else {
            fields[idx].x_pct = Math.max(0, Math.min(100 - orig.w_pct, +(orig.x_pct + dxPct).toFixed(3)));
            fields[idx].y_pct = Math.max(0, Math.min(100 - orig.h_pct, +(orig.y_pct + dyPct).toFixed(3)));
            box.style.left = fields[idx].x_pct + '%';
            box.style.top = fields[idx].y_pct + '%';
          }
          syncHiddenInput();
        }

        function onUp() {
          document.removeEventListener('mousemove', onMove);
          document.removeEventListener('mouseup', onUp);
        }

        document.addEventListener('mousemove', onMove);
        document.addEventListener('mouseup', onUp);
      });
    }

    function uploadRasterPage(pageNum, totalPages, canvas) {
      var dataUrl = canvas.toDataURL('image/png');
      var payload = {
        page_number: pageNum,
        total_pages: totalPages,
        image_base64: dataUrl
      };
      if (typeof csrfData !== 'undefined') {
        payload[csrfData.token_name] = csrfData.hash;
      }
      return $.post(cfg.rasterUploadUrl, payload);
    }

    pdfjsLib.getDocument(cfg.pdfUrl).promise.then(async function (pdf) {
      var numPages = pdf.numPages;
      if (cfg.needsClientRaster && $rasterStatus.length) {
        $rasterStatus.show().text('Preparing ' + numPages + ' page image(s) for modern PDF compatibility...');
        $('#esign-save-draft, #esign-send-btn').prop('disabled', true);
      }

      for (var p = 1; p <= numPages; p++) {
        var page = await pdf.getPage(p);
        var viewport = page.getViewport({ scale: 1.7 });

        var pageWrap = document.createElement('div');
        pageWrap.className = 'esign-page-wrap';
        pageWrap.dataset.page = p;
        pageWrap.style.maxWidth = viewport.width + 'px';

        var canvas = document.createElement('canvas');
        canvas.width = viewport.width;
        canvas.height = viewport.height;
        pageWrap.appendChild(canvas);
        container.appendChild(pageWrap);

        await page.render({
          canvasContext: canvas.getContext('2d'),
          viewport: viewport
        }).promise;

        if (cfg.needsClientRaster) {
          await uploadRasterPage(p, numPages, canvas);
        }

        (function (pageNumber, wrapEl) {
          wrapEl.addEventListener('click', function (e) {
            if (e.target !== wrapEl && e.target.tagName !== 'CANVAS') return;
            var rect = wrapEl.getBoundingClientRect();
            var sz = defaultSize(activeTool);
            var xPct = ((e.clientX - rect.left) / rect.width) * 100 - sz.w / 2;
            var yPct = ((e.clientY - rect.top) / rect.height) * 100 - sz.h / 2;
            xPct = Math.max(0, Math.min(100 - sz.w, +xPct.toFixed(3)));
            yPct = Math.max(0, Math.min(100 - sz.h, +yPct.toFixed(3)));

            var activeId = $signerSelect.val();
            var newField = {
              field_type: activeTool,
              page_number: pageNumber,
              x_pct: xPct,
              y_pct: yPct,
              w_pct: sz.w,
              h_pct: sz.h,
              required: 1,
              label: ''
            };
            if (cfg.isTemplate) {
              newField.slot = parseInt(activeId, 10);
            } else {
              newField.signer_id = parseInt(activeId, 10);
            }
            fields.push(newField);
            selectedFieldIdx = fields.length - 1;
            renderAllFields();
            renderSelectedProps();
          });
        })(p, pageWrap);
      }

      if (cfg.needsClientRaster) {
        $rasterStatus.removeClass('alert-info').addClass('alert-success').text('Page images prepared.');
        $('#esign-save-draft, #esign-send-btn').prop('disabled', false);
      }
      renderAllFields();
    }).catch(function (err) {
      container.innerHTML = '<div class="alert alert-danger">Could not render PDF: ' + (err && err.message ? err.message : 'Unknown error') + '</div>';
    });
  };
})(window, jQuery);
