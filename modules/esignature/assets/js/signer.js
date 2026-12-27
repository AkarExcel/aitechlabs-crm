(function (window, $) {
  'use strict';

  window.initEsignatureSigner = function (cfg) {
    var container = document.getElementById('esign-sign-pages');
    var fields = cfg.fields || [];
    var values = {};
    var activeSigFieldId = null;
    var lastSigDataUrl = null;
    var signaturePad = null;

    function buildPages() {
      if (cfg.renderMode === 'raster_images') {
        for (var p = 1; p <= cfg.pageCount; p++) {
          var wrap = document.createElement('div');
          wrap.className = 'esign-page-wrap';
          wrap.dataset.page = p;
          wrap.style.maxWidth = '850px';
          var img = document.createElement('img');
          img.className = 'esign-page-img';
          img.src = cfg.pageBase + '/' + p;
          img.alt = 'Page ' + p;
          wrap.appendChild(img);
          container.appendChild(wrap);
        }
        renderFields();
        return;
      }

      var pdfjsLib = window.pdfjsLib;
      pdfjsLib.GlobalWorkerOptions.workerSrc = cfg.workerSrc;
      pdfjsLib.getDocument(cfg.pdfUrl).promise.then(async function (pdf) {
        for (var p = 1; p <= pdf.numPages; p++) {
          var page = await pdf.getPage(p);
          var viewport = page.getViewport({ scale: 1.65 });
          var wrap = document.createElement('div');
          wrap.className = 'esign-page-wrap';
          wrap.dataset.page = p;
          wrap.style.maxWidth = viewport.width + 'px';
          var canvas = document.createElement('canvas');
          canvas.width = viewport.width;
          canvas.height = viewport.height;
          wrap.appendChild(canvas);
          container.appendChild(wrap);
          await page.render({ canvasContext: canvas.getContext('2d'), viewport: viewport }).promise;
        }
        renderFields();
      });
    }

    function renderFields() {
      fields.forEach(function (f) {
        var $page = $('.esign-page-wrap[data-page="' + f.page_number + '"]');
        if (!$page.length) return;

        var el = document.createElement('div');
        el.className = 'esign-sign-field' + (f.is_mine ? '' : ' readonly');
        el.style.left = f.x_pct + '%';
        el.style.top = f.y_pct + '%';
        el.style.width = f.w_pct + '%';
        el.style.height = f.h_pct + '%';
        el.dataset.fieldId = f.id;

        if (!f.is_mine) {
          if (f.field_type === 'checkbox') {
            el.innerHTML = f.value === '1' ? '<strong>&#10003;</strong>' : '';
          } else if (f.field_type === 'signature' || f.field_type === 'initials') {
            el.innerHTML = '<span class="text-muted" style="font-size:11px;">Signed</span>';
          } else {
            el.textContent = f.value || '';
            el.style.fontSize = '12px';
          }
          $page.append(el);
          return;
        }

        if (f.field_type === 'date') {
          el.classList.add('filled');
          el.innerHTML = '<span style="font-size:11px;color:#065f46;font-weight:600;">' + cfg.todayDate + '</span>';
          values[f.id] = cfg.todayDate;
        } else if (f.field_type === 'name' || f.field_type === 'text') {
          var input = document.createElement('input');
          input.type = 'text';
          input.placeholder = f.label || (f.field_type === 'name' ? 'Full Name' : 'Enter text');
          if (f.field_type === 'name' && cfg.signerName) {
            input.value = cfg.signerName;
            values[f.id] = cfg.signerName;
            el.classList.add('filled');
          }
          input.addEventListener('input', function () {
            values[f.id] = input.value.trim();
            el.classList.toggle('filled', values[f.id] !== '');
            updateProgress();
          });
          el.appendChild(input);
        } else if (f.field_type === 'checkbox') {
          var chk = document.createElement('input');
          chk.type = 'checkbox';
          chk.style.width = '18px';
          chk.style.height = '18px';
          chk.addEventListener('change', function () {
            values[f.id] = chk.checked ? '1' : '0';
            el.classList.toggle('filled', chk.checked);
            updateProgress();
          });
          el.appendChild(chk);
        } else {
          // signature or initials
          var lbl = document.createElement('span');
          lbl.className = 'esign-sig-placeholder';
          lbl.style.fontSize = '11px';
          lbl.style.fontWeight = '600';
          lbl.style.color = '#1d4ed8';
          lbl.textContent = (f.field_type === 'initials' ? 'Click for Initials' : 'Click to Sign') + (Number(f.required) ? ' *' : '');
          el.appendChild(lbl);
          el.addEventListener('click', function () {
            openSignatureModal(f, el);
          });
        }

        $page.append(el);
      });
      updateProgress();
    }

    function updateProgress() {
      var remaining = 0;
      fields.forEach(function (f) {
        if (!f.is_mine || !Number(f.required)) return;
        var v = values[f.id] || '';
        if (f.field_type === 'checkbox') {
          if (v !== '1') remaining++;
        } else if (v === '') {
          remaining++;
        }
      });
      $('#esign-remaining-count').text(remaining);
    }

    $('#esign-next-btn').on('click', function () {
      for (var i = 0; i < fields.length; i++) {
        var f = fields[i];
        if (!f.is_mine || !Number(f.required)) continue;
        var v = values[f.id] || '';
        var incomplete = f.field_type === 'checkbox' ? (v !== '1') : (v === '');
        if (incomplete) {
          var $el = $('.esign-sign-field[data-field-id="' + f.id + '"]');
          if ($el.length) {
            $el[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            $el.addClass('pulse');
            setTimeout(function () { $el.removeClass('pulse'); }, 1500);
          }
          return;
        }
      }
    });

    function openSignatureModal(field, fieldEl) {
      activeSigFieldId = field.id;
      $('#esignSigModalTitle').text(field.field_type === 'initials' ? 'Add Initials' : 'Add Signature');
      $('#esign-reuse-sig-btn').toggle(!!lastSigDataUrl);
      $('#esignSigModal').modal('show');
      setTimeout(function () {
        var canvas = document.getElementById('esign-draw-canvas');
        var ratio = Math.max(window.devicePixelRatio || 1, 1);
        canvas.width = canvas.offsetWidth * ratio;
        canvas.height = canvas.offsetHeight * ratio;
        canvas.getContext('2d').scale(ratio, ratio);
        signaturePad = new window.SignaturePad(canvas, { maxWidth: 2.5 });
      }, 220);
    }

    $('#esign-draw-clear').on('click', function () {
      if (signaturePad) signaturePad.clear();
    });

    function applySigDataUrl(dataUrl) {
      if (!activeSigFieldId || !dataUrl) return;
      values[activeSigFieldId] = dataUrl;
      lastSigDataUrl = dataUrl;
      var $el = $('.esign-sign-field[data-field-id="' + activeSigFieldId + '"]');
      $el.addClass('filled').empty().append($('<img>').attr('src', dataUrl));
      $('#esignSigModal').modal('hide');
      updateProgress();
    }

    $('#esign-reuse-sig-btn').on('click', function () {
      if (lastSigDataUrl) applySigDataUrl(lastSigDataUrl);
    });

    $('#esign-apply-sig-btn').on('click', function () {
      var activeTab = $('#esignSigTabs li.active a').attr('href');
      if (activeTab === '#esign-tab-draw') {
        if (!signaturePad || signaturePad.isEmpty()) {
          alert('Please draw your signature first.');
          return;
        }
        applySigDataUrl(signaturePad.toDataURL('image/png'));
      } else if (activeTab === '#esign-tab-type') {
        var txt = ($('#esign-type-input').val() || '').trim();
        if (!txt) {
          alert('Please type your signature.');
          return;
        }
        var c = document.createElement('canvas');
        c.width = 560;
        c.height = 160;
        var ctx = c.getContext('2d');
        ctx.clearRect(0, 0, c.width, c.height);
        ctx.font = 'italic 54px Georgia, "Times New Roman", serif';
        ctx.fillStyle = '#0f172a';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(txt, c.width / 2, c.height / 2);
        applySigDataUrl(c.toDataURL('image/png'));
      } else if (activeTab === '#esign-tab-upload') {
        var fileInput = document.getElementById('esign-upload-input');
        if (!fileInput.files || !fileInput.files[0]) {
          alert('Please choose a PNG or JPG image.');
          return;
        }
        var reader = new FileReader();
        reader.onload = function (ev) {
          var img = new Image();
          img.onload = function () {
            var c = document.createElement('canvas');
            c.width = Math.min(600, img.width);
            c.height = Math.round(c.width * (img.height / Math.max(1, img.width)));
            c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
            applySigDataUrl(c.toDataURL('image/png'));
          };
          img.src = ev.target.result;
        };
        reader.readAsDataURL(fileInput.files[0]);
      }
    });

    $('#esign-submit-form').on('submit', function (e) {
      var missing = [];
      fields.forEach(function (f) {
        if (!f.is_mine || !Number(f.required)) return;
        var v = values[f.id] || '';
        if ((f.field_type === 'checkbox' && v !== '1') || (f.field_type !== 'checkbox' && v === '')) {
          missing.push(f);
        }
      });
      if (missing.length > 0) {
        e.preventDefault();
        alert('Please complete all ' + missing.length + ' required field(s) before finishing.');
        $('#esign-next-btn').click();
        return;
      }
      if ($('#agree_electronic').length && !$('#agree_electronic').is(':checked')) {
        e.preventDefault();
        alert('Please tick the electronic signature agreement checkbox.');
        return;
      }

      var $hiddenWrap = $('#esign-hidden-fields').empty();
      Object.keys(values).forEach(function (fid) {
        $('<input>').attr({
          type: 'hidden',
          name: 'fields[' + fid + ']',
          value: values[fid]
        }).appendTo($hiddenWrap);
      });
    });

    buildPages();
  };
})(window, jQuery);
