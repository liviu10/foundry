/*
 * Foundry Live Demo frontend (vanilla JS, zero dependencies, strict CSP compliant).
 * Talks solely to same-origin /demo/api/* endpoints backed by the isolated PHP 8.3 container.
 */
(function () {
  'use strict';

  var app = document.getElementById('demo-app');
  if (!app) { return; }

  function esc(val) {
    return String(val === null || val === undefined ? '' : val)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function postJson(url, body) {
    return fetch(url, {
      method: 'POST',
      credentials: 'omit',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify(body || {})
    }).then(function (res) {
      return res.json().then(function (data) {
        if (!res.ok) {
          throw new Error((data && data.error) ? data.error : ('HTTP ' + res.status));
        }
        return data;
      });
    });
  }

  function renderClasses(panelName, classes) {
    if (!classes || !classes.length) { return; }
    var box = document.querySelector('[data-classes-for="' + panelName + '"]');
    if (!box) { return; }
    var html = '<span class="demo-classes-label">Classes executed</span>';
    for (var i = 0; i < classes.length; i++) {
      html += '<a class="demo-class-badge is-active" href="' + esc(classes[i].url) + '"><code>' + esc(classes[i].name) + '</code></a>';
    }
    box.innerHTML = html;
  }

  function renderFooterMeta(data) {
    var parts = [];
    if (data.timing) {
      parts.push('Executed in <strong>' + esc(data.timing.formatted) + '</strong>');
      parts.push('Peak RAM: <strong>' + esc(data.timing.peak_memory_mb) + ' MB</strong>');
    }
    if (data.runtime) {
      parts.push('PHP ' + esc(data.runtime.php) + ' (limit ' + esc(data.runtime.memory_limit) + ')');
    }
    var html = '';
    if (parts.length) {
      html += '<p class="demo-telemetry">' + parts.join(' · ') + '</p>';
    }
    if (data.code) {
      html += '<details class="demo-code-details"><summary>Exact PHP code executed</summary><div class="codeblock"><pre><code>' + esc(data.code) + '</code></pre></div></details>';
    }
    return html;
  }

  function setLoading(el, text) {
    el.innerHTML = '<p class="muted-note">' + esc(text || 'Running in PHP 8.3 sandbox…') + '</p>';
  }

  function setError(el, err) {
    el.innerHTML = '<div class="callout callout-warning"><p><strong>Demo backend unavailable:</strong> ' + esc(err && err.message ? err.message : String(err)) + '</p></div>';
  }

  // ---- healthcheck banner
  var runtimeEl = document.getElementById('demo-runtime');
  if (runtimeEl) {
    fetch('/demo/api/health', { credentials: 'omit', headers: { 'Accept': 'application/json' } })
      .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
      .then(function (d) {
        var rt = d.runtime || {};
        runtimeEl.innerHTML = '<span class="ci-pill ci-passing"><span class="ci-dot" aria-hidden="true"></span><strong>Sandbox online</strong></span>'
          + '<span class="demo-runtime-meta">PHP ' + esc(rt.php || '8.3') + ' · memory_limit ' + esc(rt.memory_limit || '24M') + ' · ' + esc(rt.container_profile || '') + '</span>';
      })
      .catch(function () {
        runtimeEl.innerHTML = '<span class="ci-pill ci-partial"><span class="ci-dot" aria-hidden="true"></span><strong>Sandbox offline</strong></span>'
          + '<span class="demo-runtime-meta">Start the isolated foundry-demo container to execute live PHP 8.3 requests.</span>';
      });
  }

  // ---- tabs
  var tabs = Array.prototype.slice.call(document.querySelectorAll('[data-demo-tab]'));
  var panels = Array.prototype.slice.call(document.querySelectorAll('[data-demo-panel]'));
  var loaded = {};

  function activateTab(id) {
    tabs.forEach(function (t) {
      var on = t.getAttribute('data-demo-tab') === id;
      t.classList.toggle('is-active', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    panels.forEach(function (p) {
      var on = p.getAttribute('data-demo-panel') === id;
      p.classList.toggle('is-active', on);
      p.hidden = !on;
    });
    if (!loaded[id]) {
      loaded[id] = true;
      if (id === 'fail-loudly') { runFailLoudly(); }
      else if (id === 'romania') { runRoWorkdays(); }
      else if (id === 'security') { runSecurity('crypt', 'tamper'); }
      else if (id === 'pipeline') { runPipeQuery(); }
    }
  }

  tabs.forEach(function (t) {
    t.addEventListener('click', function () {
      var id = t.getAttribute('data-demo-tab');
      if (history.replaceState) { history.replaceState(null, '', '#' + id); }
      activateTab(id);
    });
  });

  // ---- Demo 1: Streaming CSV & XLSX benchmark
  var formStream = document.getElementById('form-streaming');
  var outStream = document.getElementById('out-streaming');
  var historyBox = document.getElementById('streaming-history');
  var historyBody = document.getElementById('streaming-history-body');
  var streamRunning = false;

  function runStreaming(e) {
    if (e) { e.preventDefault(); }
    if (streamRunning) { return; }
    var submitBtn = formStream ? formStream.querySelector('button[type="submit"]') : null;
    var format = document.getElementById('stream-format').value;
    var rows = Number(document.getElementById('stream-rows').value || 10000);
    streamRunning = true;
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = 'Running…';
    }
    setLoading(outStream, 'Streaming ' + rows.toLocaleString() + ' ' + format.toUpperCase() + ' rows inside 48 MB RAM / 0.5 CPU container (write + re-import + validation)…');
    postJson('/demo/api/streaming', { action: 'benchmark', format: format, rows: rows })
      .then(function (d) {
        renderClasses('streaming', d.classes);
        var m = d.metrics;
        var html = '<div class="demo-kpi-grid">'
          + '<div class="demo-kpi"><strong>' + esc(Number(m.rows_per_sec).toLocaleString()) + ' / s</strong><span>End-to-end throughput</span></div>'
          + '<div class="demo-kpi"><strong>' + esc(m.total_formatted) + '</strong><span>Write ' + esc(m.write_formatted) + ' · Import ' + esc(m.import_formatted) + '</span></div>'
          + '<div class="demo-kpi"><strong>' + esc(m.memory_peak_mb) + ' MB</strong><span>Peak RAM (limit ' + esc(m.memory_limit) + ')</span></div>'
          + '<div class="demo-kpi"><strong>' + esc(m.file_size) + '</strong><span>' + esc(Number(m.rows_valid).toLocaleString()) + ' valid · ' + esc(m.rows_invalid) + ' invalid (' + esc(m.batches) + ' batches)</span></div>'
          + '</div>';

        if (d.extrapolation) {
          var ex = d.extrapolation;
          html += '<div class="demo-extrapolation">'
            + '<div class="demo-extrapolation-head"><strong>Extrapolated to ' + esc(Number(ex.target_rows).toLocaleString()) + ' ' + esc(d.format.toUpperCase()) + ' rows</strong>'
            + '<span class="demo-extrapolation-tag">O(n) time &amp; disk · O(1) flat RAM</span></div>'
            + '<div class="demo-extrapolation-grid">'
            + '<div><span>Est. total time</span><strong>~' + esc(ex.total_formatted) + '</strong><small>Write ~' + esc(ex.write_formatted) + ' · Import ~' + esc(ex.import_formatted) + '</small></div>'
            + '<div><span>Expected peak RAM</span><strong>~' + esc(ex.peak_memory_mb) + ' MB</strong><small>Constant O(1) — does not grow with rows</small></div>'
            + '<div><span>Est. file size</span><strong>~' + esc(ex.file_size) + '</strong><small>' + esc(ex.scale_factor) + '× current run</small></div>'
            + '</div>'
            + '<p class="demo-disclaimer">' + esc(ex.note) + '</p>'
            + '</div>';
        }

        html += '<div class="callout callout-tip"><p><strong>Formula injection neutralized (' + esc(m.formulas_neutralized) + ' cells):</strong> <code>' + esc(m.formula_sample) + '</code></p></div>';

        if (d.sample_errors && d.sample_errors.length) {
          html += '<h4>Sample validation errors (metadata only — zero PII)</h4><div class="table-wrap"><table><thead><tr><th>File</th><th>Row</th><th>Column</th><th>Code</th><th>Message</th></tr></thead><tbody>';
          d.sample_errors.forEach(function (err) {
            html += '<tr><td><code>' + esc(err.file) + '</code></td><td>' + esc(err.row) + '</td><td><code>' + esc(err.column) + '</code></td><td><code>' + esc(err.code) + '</code></td><td>' + esc(err.message) + '</td></tr>';
          });
          html += '</tbody></table></div>';
        }

        html += '<p><a class="btn btn-ghost" href="' + esc(d.download_url) + '">Download generated .' + esc(d.format) + ' sample</a></p>';
        html += renderFooterMeta(d);
        outStream.innerHTML = html;

        if (historyBox && historyBody) {
          historyBox.hidden = false;
          var tr = document.createElement('tr');
          tr.innerHTML = '<td><code>' + esc(d.format.toUpperCase()) + '</code></td>'
            + '<td>' + esc(Number(m.rows_total).toLocaleString()) + '</td>'
            + '<td>' + esc(m.write_formatted) + '</td>'
            + '<td>' + esc(m.import_formatted) + '</td>'
            + '<td><strong>' + esc(m.total_formatted) + '</strong></td>'
            + '<td><strong>' + esc(Number(m.rows_per_sec).toLocaleString()) + ' rows/s</strong></td>'
            + '<td><strong>' + esc(m.memory_peak_mb) + ' MB</strong></td>'
            + '<td>' + esc(m.file_size) + '</td>';
          historyBody.insertBefore(tr, historyBody.firstChild);
        }
      })
      .catch(function (err) { setError(outStream, err); })
      .then(function () {
        streamRunning = false;
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.textContent = 'Run live benchmark';
        }
      });
  }
  if (formStream) { formStream.addEventListener('submit', runStreaming); }

  var formInspect = document.getElementById('form-streaming-inspect');
  var outInspect = document.getElementById('out-streaming-inspect');
  if (formInspect) {
    formInspect.addEventListener('submit', function (e) {
      e.preventDefault();
      setLoading(outInspect, 'Validating CSV via Csv::import()…');
      postJson('/demo/api/streaming', { action: 'inspect', csv: document.getElementById('stream-csv').value })
        .then(function (d) {
          if (!d.ok) {
            outInspect.innerHTML = '<div class="callout callout-warning"><p><code>' + esc(d.error) + '</code></p></div>' + renderFooterMeta(d);
            return;
          }
          var html = '<p><strong>' + esc(d.valid_count) + '</strong> valid rows · <strong>' + esc(d.error_count) + '</strong> validation errors.</p>';
          if (d.sample_errors && d.sample_errors.length) {
            html += '<div class="table-wrap"><table><thead><tr><th>Row</th><th>Column</th><th>Code</th><th>Message</th></tr></thead><tbody>';
            d.sample_errors.forEach(function (err) {
              html += '<tr><td>' + esc(err.row) + '</td><td><code>' + esc(err.column) + '</code></td><td><code>' + esc(err.code) + '</code></td><td>' + esc(err.message) + '</td></tr>';
            });
            html += '</tbody></table></div>';
          }
          html += renderFooterMeta(d);
          outInspect.innerHTML = html;
        })
        .catch(function (err) { setError(outInspect, err); });
    });
  }

  // ---- Demo 2: Fail Loudly
  var formFl = document.getElementById('form-fail-loudly');
  var outFl = document.getElementById('out-fail-loudly');
  var flCase = document.getElementById('fl-case');
  var flValue = document.getElementById('fl-value');

  function runFailLoudly(e) {
    if (e) { e.preventDefault(); }
    setLoading(outFl, 'Running Native PHP vs. Foundry…');
    postJson('/demo/api/fail-loudly', { case: flCase.value, value: flValue.value })
      .then(function (d) {
        renderClasses('fail-loudly', d.classes);
        var f = d.foundry;
        var fBody = f.status === 'exception'
          ? '<p><span class="demo-tag demo-tag-ok">Explicit Exception</span> <code>' + esc(f.exception) + '</code></p>'
            + '<p><code>' + esc(f.message) + '</code></p>'
            + '<p class="muted-note">Input leaked in error message: <strong>' + (f.pii_safe ? 'No (PII-safe)' : 'Yes') + '</strong></p>'
          : '<p><span class="demo-tag demo-tag-ok">Valid &amp; Strict</span></p><p><code>' + esc(f.value) + '</code></p>';

        outFl.innerHTML = '<div class="demo-compare">'
          + '<div class="demo-compare-col demo-col-native"><h3>Native PHP</h3><p><code>' + esc(d.native.expression) + '</code></p><p class="demo-result-val">' + esc(d.native.result) + '</p><p class="muted-note">' + esc(d.native.pitfall) + '</p></div>'
          + '<div class="demo-compare-col demo-col-foundry"><h3>Foundry</h3>' + fBody + '</div>'
          + '</div>' + renderFooterMeta(d);
      })
      .catch(function (err) { setError(outFl, err); });
  }

  if (formFl) { formFl.addEventListener('submit', runFailLoudly); }
  document.querySelectorAll('[data-fl-preset]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('[data-fl-preset]').forEach(function (b) { b.classList.remove('is-active'); });
      btn.classList.add('is-active');
      flCase.value = btn.getAttribute('data-fl-preset');
      flValue.value = btn.getAttribute('data-fl-value');
      runFailLoudly();
    });
  });

  // ---- Demo 3: Enterprise Romania
  var formRoGen = document.getElementById('form-ro-generate');
  var formRoVal = document.getElementById('form-ro-validate');
  var outRoVal = document.getElementById('out-ro-validate');
  var formRoWork = document.getElementById('form-ro-workdays');
  var outRoWork = document.getElementById('out-ro-workdays');

  if (formRoGen) {
    formRoGen.addEventListener('submit', function (e) {
      e.preventDefault();
      var seed = Number(document.getElementById('ro-seed').value || 42);
      setLoading(outRoVal, 'Generating deterministic identity with Faker(seed: ' + seed + ')…');
      postJson('/demo/api/romania', { action: 'generate', seed: seed })
        .then(function (d) {
          renderClasses('romania', d.classes);
          document.getElementById('ro-cnp').value = d.person.cnp;
          document.getElementById('ro-cui').value = 'RO' + d.company.cui;
          document.getElementById('ro-iban').value = d.company.iban;
          document.getElementById('ro-phone').value = d.person.phone;
          document.getElementById('ro-email').value = d.person.email;
          outRoVal.innerHTML = '<div class="callout callout-tip"><p><strong>' + esc(d.person.name) + '</strong> (' + esc(d.person.sex) + ', born ' + esc(d.person.birthDate) + ', age ' + esc(d.person.age) + ') · ' + esc(d.company.name) + ' · Masked IBAN: <code>' + esc(d.company.masked_iban) + '</code></p><p class="muted-note">' + esc(d.person.address) + '</p></div>' + renderFooterMeta(d);
        })
        .catch(function (err) { setError(outRoVal, err); });
    });
  }

  if (formRoVal) {
    formRoVal.addEventListener('submit', function (e) {
      e.preventDefault();
      setLoading(outRoVal, 'Validating via RoValidator + Validator…');
      postJson('/demo/api/romania', {
        action: 'validate',
        cnp: document.getElementById('ro-cnp').value,
        cui: document.getElementById('ro-cui').value,
        iban: document.getElementById('ro-iban').value,
        phone: document.getElementById('ro-phone').value,
        email: document.getElementById('ro-email').value
      }).then(function (d) {
        renderClasses('romania', d.classes);
        var html = '<p><span class="demo-tag ' + (d.passes ? 'demo-tag-ok' : 'demo-tag-warn') + '">' + (d.passes ? 'All fields valid' : 'Validation failed') + '</span></p>';
        if (d.cnp_info) {
          html += '<p><strong>CNP decoded:</strong> ' + esc(d.cnp_info.sex) + ' · born ' + esc(d.cnp_info.birthDate) + ' (age ' + esc(d.cnp_info.age) + ') · county code <code>' + esc(d.cnp_info.county) + '</code></p>';
        } else if (d.cnp_error) {
          html += '<p><strong>CNP error (no PII leaked):</strong> <code>' + esc(d.cnp_error) + '</code></p>';
        }
        if (d.normalized_phone) {
          html += '<p><strong>Normalized phone:</strong> <code>' + esc(d.normalized_phone) + '</code> · <strong>Masked IBAN:</strong> <code>' + esc(d.masked.iban) + '</code></p>';
        }
        var errKeys = Object.keys(d.errors || {});
        if (errKeys.length) {
          html += '<ul>';
          errKeys.forEach(function (k) {
            html += '<li><code>' + esc(k) + '</code> (' + esc((d.codes && d.codes[k]) || '') + '): ' + esc(d.errors[k]) + '</li>';
          });
          html += '</ul>';
        }
        html += renderFooterMeta(d);
        outRoVal.innerHTML = html;
      }).catch(function (err) { setError(outRoVal, err); });
    });
  }

  function runRoWorkdays(e) {
    if (e) { e.preventDefault(); }
    setLoading(outRoWork, 'Calculating Romanian legal working days…');
    postJson('/demo/api/romania', {
      action: 'workdays',
      start_date: document.getElementById('ro-start').value,
      days: Number(document.getElementById('ro-days').value || 15)
    }).then(function (d) {
      if (!d.ok) {
        outRoWork.innerHTML = '<div class="callout callout-warning"><p><code>' + esc(d.error) + '</code></p></div>' + renderFooterMeta(d);
        return;
      }
      var html = '<div class="demo-kpi-grid demo-kpi-2">'
        + '<div class="demo-kpi"><strong>' + esc(d.deadline_ro) + '</strong><span>' + esc(d.deadline) + '</span></div>'
        + '<div class="demo-kpi"><strong>' + esc(d.calendar_days) + ' calendar days</strong><span>' + esc(d.working_days) + ' working · ' + esc(d.weekends_skipped) + ' weekend · ' + esc(d.holidays_skipped.length) + ' holiday(s)</span></div>'
        + '</div>';
      html += '<p class="muted-note">Orthodox Easter: <strong>' + esc(d.orthodox_easter) + '</strong> (' + esc(d.total_holidays_in_year) + ' statutory holidays in year)</p>';
      if (d.holidays_skipped.length) {
        html += '<ul>';
        d.holidays_skipped.forEach(function (h) {
          html += '<li><strong>' + esc(h.date) + '</strong> — ' + esc(h.name) + '</li>';
        });
        html += '</ul>';
      }
      html += renderFooterMeta(d);
      outRoWork.innerHTML = html;
    }).catch(function (err) { setError(outRoWork, err); });
  }
  if (formRoWork) { formRoWork.addEventListener('submit', runRoWorkdays); }

  // ---- Demo 4: Security Sandbox
  var outSec = document.getElementById('out-security');
  function runSecurity(sub, mode) {
    setLoading(outSec, 'Executing security test (' + sub + ' / ' + mode + ')…');
    postJson('/demo/api/security', { sub: sub, mode: mode })
      .then(function (d) {
        renderClasses('security', d.classes);
        var badge = d.blocked
          ? '<span class="demo-tag demo-tag-ok">Attack blocked / sanitized</span>'
          : '<span class="demo-tag demo-tag-ok">Verified securely</span>';
        var html = '<p>' + badge + ' ' + esc(d.summary) + '</p>'
          + '<div class="codeblock"><pre><code>' + esc(JSON.stringify(d.details, null, 2)) + '</code></pre></div>'
          + renderFooterMeta(d);
        outSec.innerHTML = html;
      })
      .catch(function (err) { setError(outSec, err); });
  }

  document.querySelectorAll('[data-sec-sub]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('[data-sec-sub]').forEach(function (b) { b.classList.remove('is-active'); });
      btn.classList.add('is-active');
      runSecurity(btn.getAttribute('data-sec-sub'), btn.getAttribute('data-sec-mode'));
    });
  });

  // ---- Demo 5: Web & Data Pipeline
  var formPipe = document.getElementById('form-pipe-query');
  var outPipe = document.getElementById('out-pipe-query');
  function runPipeQuery(e) {
    if (e) { e.preventDefault(); }
    setLoading(outPipe, 'Querying SQLite :memory: with Paginator & FormBuilder…');
    postJson('/demo/api/pipeline', {
      action: 'query',
      search: document.getElementById('pipe-search').value,
      sort: document.getElementById('pipe-sort').value,
      order: document.getElementById('pipe-order').value,
      page: 1
    }).then(function (d) {
      renderClasses('pipeline', d.classes);
      var html = '';
      if (d.query.sort_rejected) {
        html += '<div class="callout callout-tip"><p><strong>SQL injection sort blocked:</strong> requested <code>' + esc(d.query.requested_sort) + '</code> was rejected by Paginator whitelist; fell back safely to <code>' + esc(d.query.effective_sort) + ' ' + esc(d.query.effective_order.toUpperCase()) + '</code>.</p></div>';
      }
      html += '<p class="muted-note">Generated SQL: <code>' + esc(d.query.sql) + '</code> · Matching rows: <strong>' + esc(d.pagination.total) + '</strong></p>';
      html += '<div class="table-wrap"><table><thead><tr><th>ID</th><th>Name</th><th>Email</th><th>City</th><th>Balance</th></tr></thead><tbody>';
      d.items.forEach(function (row) {
        html += '<tr><td>' + esc(row.id) + '</td><td>' + esc(row.name) + '</td><td><code>' + esc(row.email) + '</code></td><td>' + esc(row.city) + '</td><td>' + esc(row.balance) + '</td></tr>';
      });
      html += '</tbody></table></div>';
      html += '<details class="demo-code-details"><summary>FormBuilder rules derived automatically from SQLite PRAGMA table_info</summary><div class="codeblock"><pre><code>' + esc(JSON.stringify(d.form_builder.rules, null, 2)) + '</code></pre></div></details>';
      html += renderFooterMeta(d);
      outPipe.innerHTML = html;
    }).catch(function (err) { setError(outPipe, err); });
  }
  if (formPipe) { formPipe.addEventListener('submit', runPipeQuery); }

  var outBot = document.getElementById('out-pipe-bot');
  document.querySelectorAll('[data-bot-mode]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      setLoading(outBot, 'Checking BotDetection…');
      postJson('/demo/api/pipeline', { action: 'bot', mode: btn.getAttribute('data-bot-mode') })
        .then(function (d) {
          var badge = d.blocked
            ? '<span class="demo-tag demo-tag-warn">Blocked (' + esc(d.reason) + ')</span>'
            : '<span class="demo-tag demo-tag-ok">Allowed (human)</span>';
          outBot.innerHTML = '<p>' + badge + ' ' + esc(d.description) + '</p>'
            + (d.exception ? '<p><code>' + esc(d.exception) + '</code></p>' : '')
            + renderFooterMeta(d);
        })
        .catch(function (err) { setError(outBot, err); });
    });
  });

  var outRl = document.getElementById('out-pipe-rl');
  function runRl(reset) {
    postJson('/demo/api/pipeline', { action: 'ratelimit', reset: !!reset })
      .then(function (d) {
        var badge = d.allowed
          ? '<span class="demo-tag demo-tag-ok">Allowed (' + esc(d.attempts) + '/' + esc(d.max_attempts) + ')</span>'
          : '<span class="demo-tag demo-tag-warn">Blocked (429 · retry in ' + esc(d.retry_after) + 's)</span>';
        outRl.innerHTML = '<p>' + badge + ' Remaining: <strong>' + esc(d.remaining) + '</strong> / ' + esc(d.max_attempts) + ' per ' + esc(d.decay_seconds) + 's</p>'
          + (d.exception ? '<p><code>' + esc(d.exception) + '</code></p>' : '')
          + renderFooterMeta(d);
      })
      .catch(function (err) { setError(outRl, err); });
  }
  var btnRlHit = document.getElementById('btn-rl-hit');
  var btnRlReset = document.getElementById('btn-rl-reset');
  if (btnRlHit) { btnRlHit.addEventListener('click', function () { runRl(false); }); }
  if (btnRlReset) { btnRlReset.addEventListener('click', function () { runRl(true); }); }

  // Activate tab from hash if provided
  var hash = (window.location.hash || '').replace(/^#/, '');
  if (hash && document.getElementById('panel-' + hash)) {
    activateTab(hash);
  }
})();
