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

  // ---- Helper: human-readable labels & detail tables
  var DETAIL_LABELS = {
    original_tail: 'Original ciphertext (tail)',
    tampered_tail: 'Tampered ciphertext (tail)',
    encrypt_context: 'Encryption context',
    decrypt_context: 'Decryption context attempted',
    ciphertext_preview: 'Ciphertext preview',
    decrypted: 'Decrypted plaintext',
    context: 'Bound context',
    forged_header: 'Forged JWT header',
    ttl_seconds: 'Token TTL (seconds)',
    verified_after_seconds: 'Verified after (seconds)',
    token_preview: 'JWT preview',
    claims: 'Verified claims',
    payload: 'Attack payload',
    submitted_value: 'Sensitive XML value sent',
    schema_errors: 'libxml XSD errors returned',
    value_redacted: 'Sensitive value masked ("?")',
    raw_line_count: 'Output log lines written',
    sanitized_log_line: 'Final sanitized log entry',
    secret_leaked: 'Any secret/CNP leaked',
    archive_entries: 'Entries inside ZIP archive',
    files_written_to_disk: 'Files written to target dir',
    native_instantiated: 'Object instantiated by native unserialize()',
    open_redirect_checks: 'Url::isLocal() results per attack URL',
    host_header_attack: 'Untrusted HTTP_HOST rejected',
    generated_nonce: 'Cryptographic CSP nonce',
    headers_emitted: 'Defensive HTTP headers generated',
    pattern: 'Tested regex pattern',
    native_return: 'Native preg_match() return value',
    dump_enabled_by_default: 'Debug::isEnabled() by default',
    sanitized_export: 'Debug::export() redacted output',
    exception: 'Exception thrown by Foundry'
  };

  var SEC_EXPECT = {
    'crypt:tamper': 'In production: any bit-flip in storage or transit fails GCM authentication before corrupted data can be used.',
    'crypt:context_swap': 'In production: ciphertext copied from one database column (e.g. IBAN) cannot be decrypted in another column (e.g. CNP).',
    'crypt:rotate': 'In production: rotate APP_KEY with zero downtime by passing [$newKey, $oldKey] to Crypt::decrypt().',
    'token:alg_none': 'In production: Token::verify() enforces HS256 exclusively and rejects unsigned "alg: none" tokens.',
    'token:expired': 'In production: every Token::sign() carries a mandatory exp claim; expired links/webhooks are always rejected.',
    'xml:xxe': 'In production: DOCTYPE and external entity resolution are blocked by default, neutralizing XXE and Billion Laughs.',
    'xml:schema_pii': 'In production: XSD validation reports line/column errors while replacing sensitive document values with "?" (GDPR-safe).',
    'log:redaction': 'In production: password/token/secret keys, Bearer tokens and Romanian CNPs are masked and newlines cannot forge log lines.',
    'zip:zip_slip': 'In production: Zip::extract() inspects all paths, symlinks and decompression ratios before writing a single byte to disk.',
    'serializer:object_injection': 'In production: Serializer::unserialize() blocks arbitrary class instantiation and recursion bombs by default.',
    'url:open_redirect': 'In production: Url::isLocal() blocks protocol-relative and backslash redirects while Url::current() enforces a trusted host whitelist.',
    'headers:csp_nonce': 'In production: one call to SecurityHeaders::send() applies nonce-based CSP, anti-clickjacking, nosniff, and HSTS on HTTPS.',
    'regex:redos': 'In production: Regex::test() turns PCRE backtrack/recursion failures into exceptions so security denylists never fail open.',
    'debug:safe_export': 'In production: forgotten Debug::dump() calls stay silent until Debug::enable() is explicitly called, and sensitive keys are redacted.'
  };

  var FL_EXPECT = {
    date: 'Foundry enforces calendar validity strictly: impossible dates like 31.02 throw UnexpectedValueException instead of rolling over to March.',
    cast: 'Foundry accepts only strict numeric strings or ints: trailing junk ("12abc") or empty strings throw instead of turning into 12 or 0.',
    money: 'Foundry computes on exact decimal strings with bcmath and allocates remainders penny-by-penny so installments always sum to 100%.',
    json: 'Foundry always throws JsonException on syntax errors, distinguishing broken JSON from a valid JSON literal null.',
    number: 'Foundry parses European/Romanian formats ("1.234,50") independently of setlocale(), preventing silent truncation to 1.234.',
    encoding: 'Foundry converts legacy Windows-1250 bytes safely via iconv and normalizes Romanian cedillas (ş/ţ) to standard comma-below (ș/ț).'
  };

  function formatDetailValue(key, val) {
    if (typeof val === 'boolean') {
      if (key === 'secret_leaked') {
        return val ? '<span class="demo-tag demo-tag-warn">Yes</span>' : '<span class="demo-tag demo-tag-ok">No (safe)</span>';
      }
      if (key === 'value_redacted') {
        return val ? '<span class="demo-tag demo-tag-ok">Yes (masked)</span>' : '<span class="demo-tag demo-tag-warn">No</span>';
      }
      return val ? 'Yes' : 'No';
    }
    if (Array.isArray(val)) {
      if (!val.length) { return '<em>none</em>'; }
      return val.map(function (item) {
        return '<div><code>' + esc(typeof item === 'object' ? JSON.stringify(item) : item) + '</code></div>';
      }).join('');
    }
    if (val && typeof val === 'object') {
      return '<code>' + esc(JSON.stringify(val)) + '</code>';
    }
    return '<code>' + esc(val) + '</code>';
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
        var expectText = FL_EXPECT[d.case] || '';
        var piiStatus = f.pii_safe ? 'No PII leaked in error' : 'Input shown';

        var fBody = f.status === 'exception'
          ? '<p><span class="demo-tag demo-tag-ok">Explicit SPL Exception</span></p>'
            + '<p><strong>Type:</strong> <code>' + esc(f.exception) + '</code></p>'
            + '<p class="demo-result-val">' + esc(f.message) + '</p>'
            + '<p class="muted-note">Error privacy check: <strong>' + esc(piiStatus) + '</strong> — reports format/type metadata, never raw user payload.</p>'
          : '<p><span class="demo-tag demo-tag-ok">Strict &amp; Exact Output</span></p>'
            + '<p class="demo-result-val">' + esc(f.value) + '</p>'
            + '<p class="muted-note">Validated and normalized without silent type coercion or locale side effects.</p>';

        var html = '<div class="demo-kpi-grid demo-kpi-3">'
          + '<div class="demo-kpi"><strong>' + esc(d.case.toUpperCase()) + '</strong><span>Input: ' + esc(d.input) + '</span></div>'
          + '<div class="demo-kpi"><strong>' + (f.status === 'exception' ? 'Caught loudly' : 'Exact result') + '</strong><span>Foundry outcome</span></div>'
          + '<div class="demo-kpi"><strong>' + (f.pii_safe ? 'PII-safe' : 'Check') + '</strong><span>' + esc(piiStatus) + '</span></div>'
          + '</div>';

        html += '<div class="demo-compare">'
          + '<div class="demo-compare-col demo-col-native">'
            + '<div class="demo-col-head"><h3>Native PHP</h3><span class="demo-tag demo-tag-warn">Silent risk</span></div>'
            + '<p class="muted-note">Call: <code>' + esc(d.native.expression) + '</code></p>'
            + '<p class="demo-result-val">' + esc(d.native.result) + '</p>'
            + '<p class="muted-note"><strong>Why it bites in production:</strong> ' + esc(d.native.pitfall) + '</p>'
          + '</div>'
          + '<div class="demo-compare-col demo-col-foundry">'
            + '<div class="demo-col-head"><h3>Foundry</h3><span class="demo-tag demo-tag-ok">Fail-fast</span></div>'
            + fBody
          + '</div>'
          + '</div>';

        if (expectText) {
          html += '<div class="callout"><p><strong>What to expect:</strong> ' + esc(expectText) + '</p></div>';
        }
        html += renderFooterMeta(d);
        outFl.innerHTML = html;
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
          var html = '<div class="callout callout-tip"><p><strong>Generated deterministic test profile (seed ' + esc(d.seed) + ')</strong> — values were copied into the validator above. Try altering any single digit in CNP, CUI or IBAN and click <strong>Validate</strong> to see Foundry catch the checksum error.</p></div>'
            + '<div class="table-wrap"><table><thead><tr><th>Attribute</th><th>Generated Value</th></tr></thead><tbody>'
            + '<tr><td>Person</td><td><strong>' + esc(d.person.name) + '</strong> (' + esc(d.person.sex) + ', born ' + esc(d.person.birthDate) + ', age ' + esc(d.person.age) + ', county <code>' + esc(d.person.county_code) + '</code>)</td></tr>'
            + '<tr><td>CNP (valid checksum)</td><td><code>' + esc(d.person.cnp) + '</code></td></tr>'
            + '<tr><td>Company &amp; CUI</td><td>' + esc(d.company.name) + ' · <code>RO' + esc(d.company.cui) + '</code></td></tr>'
            + '<tr><td>IBAN (masked preview)</td><td><code>' + esc(d.company.masked_iban) + '</code></td></tr>'
            + '<tr><td>Normalized phone</td><td><code>' + esc(d.person.normalized_phone) + '</code></td></tr>'
            + '<tr><td>Address</td><td>' + esc(d.person.address) + '</td></tr>'
            + '</tbody></table></div>'
            + renderFooterMeta(d);
          outRoVal.innerHTML = html;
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
        var errs = d.errors || {};
        var codes = d.codes || {};
        var checks = d.checks || {};

        var banner = d.passes
          ? '<div class="callout callout-tip"><p><span class="demo-tag demo-tag-ok">All 5 fields valid</span> Every Romanian identifier passed checksum/format rules and PII fields were safely masked.</p></div>'
          : '<div class="callout callout-warning"><p><span class="demo-tag demo-tag-warn">Validation failed</span> Foundry rejected invalid field(s) with stable error codes and without leaking raw sensitive values.</p></div>';

        var rows = [
          {
            field: 'cnp',
            ok: !!checks.cnp && !errs.cnp,
            info: d.cnp_info
              ? esc(d.cnp_info.sex) + ' · born ' + esc(d.cnp_info.birthDate) + ' (age ' + esc(d.cnp_info.age) + ') · county <code>' + esc(d.cnp_info.county) + '</code> · masked: <code>' + esc(d.masked.cnp) + '</code>'
              : '<code>' + esc(d.cnp_error || errs.cnp || 'Invalid CNP') + '</code>'
          },
          {
            field: 'cui',
            ok: !!checks.cui && !errs.cui,
            info: (!errs.cui && checks.cui) ? 'Valid Romanian fiscal code (checksum verified)' : '<code>' + esc(errs.cui || 'Invalid CUI/CIF') + '</code>'
          },
          {
            field: 'iban',
            ok: !!checks.iban && !errs.iban,
            info: (!errs.iban && checks.iban) ? 'Valid MOD-97 checksum · masked: <code>' + esc(d.masked.iban) + '</code>' : '<code>' + esc(errs.iban || 'Invalid IBAN') + '</code>'
          },
          {
            field: 'phone',
            ok: !!checks.phone && !errs.phone,
            info: d.normalized_phone ? 'Normalized E.164: <code>' + esc(d.normalized_phone) + '</code>' : '<code>' + esc(errs.phone || 'Invalid Romanian phone') + '</code>'
          },
          {
            field: 'email',
            ok: !errs.email,
            info: !errs.email ? 'Valid email · masked: <code>' + esc(d.masked.email) + '</code>' : '<code>' + esc(errs.email) + '</code>'
          }
        ];

        var html = banner + '<div class="table-wrap"><table><thead><tr><th>Field</th><th>Status</th><th>Rule / Decoded Output</th></tr></thead><tbody>';
        rows.forEach(function (r) {
          var st = r.ok
            ? '<span class="demo-tag demo-tag-ok">Valid</span>'
            : '<span class="demo-tag demo-tag-warn">' + esc(codes[r.field] || 'Invalid') + '</span>';
          html += '<tr><td><code>' + esc(r.field) + '</code></td><td>' + st + '</td><td>' + r.info + '</td></tr>';
        });
        html += '</tbody></table></div>' + renderFooterMeta(d);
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
        outRoWork.innerHTML = '<div class="callout callout-warning"><p><strong>Invalid date rejected by Date::parse():</strong> <code>' + esc(d.error) + '</code></p></div>' + renderFooterMeta(d);
        return;
      }
      var html = '<div class="demo-kpi-grid demo-kpi-2">'
        + '<div class="demo-kpi"><strong>' + esc(d.deadline_ro) + '</strong><span>Deadline: ' + esc(d.deadline) + '</span></div>'
        + '<div class="demo-kpi"><strong>' + esc(d.calendar_days) + ' calendar days</strong><span>' + esc(d.working_days) + ' working + ' + esc(d.weekends_skipped) + ' weekend + ' + esc(d.holidays_skipped.length) + ' holiday(s)</span></div>'
        + '</div>'
        + '<p class="muted-note">From <strong>' + esc(d.start) + '</strong> + <strong>' + esc(d.working_days) + ' working days</strong> · Orthodox Easter: <strong>' + esc(d.orthodox_easter) + '</strong> (' + esc(d.total_holidays_in_year) + ' statutory holidays in year).</p>';
      if (d.holidays_skipped.length) {
        html += '<h4>Statutory holidays automatically skipped (Labor Code art. 139)</h4>'
          + '<div class="table-wrap"><table><thead><tr><th>Date</th><th>Holiday</th><th>Falls on</th></tr></thead><tbody>';
        d.holidays_skipped.forEach(function (h) {
          html += '<tr><td><strong>' + esc(h.date) + '</strong></td><td>' + esc(h.name) + '</td><td>' + (h.weekend ? 'Weekend' : 'Weekday (skipped)') + '</td></tr>';
        });
        html += '</tbody></table></div>';
      } else {
        html += '<div class="callout"><p>No statutory Romanian public holidays fell in this interval — only weekends (' + esc(d.weekends_skipped) + ' days) were skipped. Try starting around <code>08.04.2026</code> (Easter) or <code>28.11.2026</code> (St. Andrew / Dec 1).</p></div>';
      }
      html += renderFooterMeta(d);
      outRoWork.innerHTML = html;
    }).catch(function (err) { setError(outRoWork, err); });
  }
  if (formRoWork) { formRoWork.addEventListener('submit', runRoWorkdays); }

  // ---- Demo 4: Security Sandbox (Native PHP vs. Foundry)
  var outSec = document.getElementById('out-security');
  function runSecurity(sub, mode) {
    setLoading(outSec, 'Executing security test (' + sub + ' / ' + mode + ')…');
    postJson('/demo/api/security', { sub: sub, mode: mode })
      .then(function (d) {
        renderClasses('security', d.classes);
        var expectKey = d.sub + ':' + d.mode;
        var expectNote = SEC_EXPECT[expectKey] || '';
        var badge = d.blocked
          ? '<span class="demo-tag demo-tag-ok">Attack blocked / sanitized</span>'
          : '<span class="demo-tag demo-tag-ok">Verified securely</span>';

        var html = '';
        if (d.native) {
          var fOutcome = (d.details && d.details.exception)
            ? d.details.exception
            : (d.details && d.details.sanitized_log_line)
              ? d.details.sanitized_log_line
              : (d.details && d.details.sanitized_export)
                ? d.details.sanitized_export
                : (d.details && d.details.host_header_attack)
                  ? d.details.host_header_attack
                  : (d.details && d.details.generated_nonce)
                    ? 'Nonce: ' + d.details.generated_nonce + ' (' + Object.keys(d.details.headers_emitted || {}).length + ' defensive headers)'
                    : (d.details && d.details.decrypted)
                      ? 'Decrypted cleanly: ' + d.details.decrypted
                      : d.summary;

          html += '<div class="demo-compare">'
            + '<div class="demo-compare-col demo-col-native">'
              + '<div class="demo-col-head"><h3>Native PHP (typical trap)</h3><span class="demo-tag demo-tag-warn">Vulnerability / Leak</span></div>'
              + '<p class="muted-note">Call: <code>' + esc(d.native.call) + '</code></p>'
              + '<p class="demo-result-val">' + esc(d.native.outcome) + '</p>'
              + '<p class="muted-note"><strong>What it costs you:</strong> ' + esc(d.native.cost) + '</p>'
            + '</div>'
            + '<div class="demo-compare-col demo-col-foundry">'
              + '<div class="demo-col-head"><h3>Foundry (hardened by default)</h3>' + badge + '</div>'
              + '<p><strong>' + esc(d.summary) + '</strong></p>'
              + '<p class="demo-result-val">' + esc(fOutcome) + '</p>'
              + (expectNote ? '<p class="muted-note">' + esc(expectNote) + '</p>' : '')
            + '</div>'
            + '</div>';
        } else {
          html += '<div class="callout callout-tip"><p>' + badge + ' <strong>' + esc(d.summary) + '</strong></p>'
            + (expectNote ? '<p class="muted-note">' + esc(expectNote) + '</p>' : '')
            + '</div>';
        }

        var details = d.details || {};
        var keys = Object.keys(details);
        if (keys.length) {
          html += '<h4>Evidence &amp; verification details</h4><div class="table-wrap"><table><thead><tr><th>Check / Evidence</th><th>Observed Result</th></tr></thead><tbody>';
          keys.forEach(function (k) {
            var label = DETAIL_LABELS[k] || k;
            html += '<tr><td><strong>' + esc(label) + '</strong></td><td>' + formatDetailValue(k, details[k]) + '</td></tr>';
          });
          html += '</tbody></table></div>';
        }

        html += renderFooterMeta(d);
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
      var html = '<div class="demo-kpi-grid demo-kpi-3">'
        + '<div class="demo-kpi"><strong>' + esc(d.pagination.total) + ' clients</strong><span>Showing page ' + esc(d.pagination.page) + ' of ' + esc(d.pagination.pages) + ' (' + esc(d.items.length) + ' rows)</span></div>'
        + '<div class="demo-kpi"><strong>' + esc(d.query.effective_sort + ' ' + d.query.effective_order.toUpperCase()) + '</strong><span>Effective ORDER BY</span></div>'
        + '<div class="demo-kpi"><strong>' + (d.query.sort_rejected ? 'SQLi Blocked' : 'Whitelisted') + '</strong><span>' + (d.query.sort_rejected ? 'Fell back safely to default sort' : 'Column verified by Paginator') + '</span></div>'
        + '</div>';

      if (d.query.sort_rejected) {
        html += '<div class="callout callout-tip"><p><span class="demo-tag demo-tag-ok">Injection neutralized</span> Requested sort <code>' + esc(d.query.requested_sort) + '</code> is not in the developer whitelist (<code>name</code>, <code>city</code>, <code>balance</code>), so <code>Paginator</code> ignored it and used <code>' + esc(d.query.effective_sort) + ' ' + esc(d.query.effective_order.toUpperCase()) + '</code>.</p></div>';
      }

      var paramsText = (d.query.params && d.query.params.length) ? JSON.stringify(d.query.params) : '[] (no search filter)';
      html += '<p class="muted-note"><strong>Parameterized SQL:</strong> <code>' + esc(d.query.sql) + '</code> · <strong>Bound params:</strong> <code>' + esc(paramsText) + '</code></p>';

      if (d.items.length) {
        html += '<div class="table-wrap"><table><thead><tr><th>ID</th><th>Name</th><th>Email</th><th>City</th><th>Balance</th></tr></thead><tbody>';
        d.items.forEach(function (row) {
          html += '<tr><td>' + esc(row.id) + '</td><td><strong>' + esc(row.name) + '</strong></td><td><code>' + esc(row.email) + '</code></td><td>' + esc(row.city) + '</td><td>' + esc(row.balance) + '</td></tr>';
        });
        html += '</tbody></table></div>';
      } else {
        html += '<div class="callout"><p>No clients matched your search filter — try clearing the search box or searching for a Romanian city (e.g. <code>Sibiu</code> or <code>Cluj</code>).</p></div>';
      }

      if (d.form_builder && d.form_builder.fields) {
        var rulesMap = d.form_builder.rules || {};
        html += '<details class="demo-code-details"><summary>FormBuilder: HTML fields &amp; Validator rules auto-derived from SQLite schema (' + esc(d.form_builder.fields.length) + ' fields)</summary>'
          + '<p class="muted-note">Read directly from <code>PRAGMA table_info(clients)</code> — zero ORM models or manual boilerplate needed.</p>'
          + '<div class="table-wrap"><table><thead><tr><th>Column</th><th>Input type</th><th>Required</th><th>Auto-generated Validator rules</th></tr></thead><tbody>';
        d.form_builder.fields.forEach(function (fld) {
          var r = rulesMap[fld.name] || [];
          html += '<tr><td><code>' + esc(fld.name) + '</code></td><td><code>' + esc(fld.type) + '</code></td><td>' + (fld.required ? 'Yes' : 'No') + '</td><td><code>' + esc(Array.isArray(r) ? r.join('|') : String(r)) + '</code></td></tr>';
        });
        html += '</tbody></table></div></details>';
      }

      html += renderFooterMeta(d);
      outPipe.innerHTML = html;
    }).catch(function (err) { setError(outPipe, err); });
  }
  if (formPipe) { formPipe.addEventListener('submit', runPipeQuery); }

  var outBot = document.getElementById('out-pipe-bot');
  document.querySelectorAll('[data-bot-mode]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('[data-bot-mode]').forEach(function (b) { b.classList.remove('is-active'); });
      btn.classList.add('is-active');
      setLoading(outBot, 'Checking BotDetection…');
      postJson('/demo/api/pipeline', { action: 'bot', mode: btn.getAttribute('data-bot-mode') })
        .then(function (d) {
          var calloutCls = d.blocked ? 'callout callout-warning' : 'callout callout-tip';
          var badge = d.blocked
            ? '<span class="demo-tag demo-tag-warn">Blocked (' + esc(d.reason) + ')</span>'
            : '<span class="demo-tag demo-tag-ok">Allowed (human)</span>';
          var expect = d.blocked
            ? 'In a real POST handler, BotDetection::check() throws before any database write or email is sent — zero third-party CAPTCHA needed.'
            : 'Submission took >= 3s, the honeypot field stayed empty, and the HMAC timestamp signature matched.';
          outBot.innerHTML = '<div class="' + calloutCls + '"><p>' + badge + ' <strong>' + esc(d.description) + '</strong></p><p class="muted-note">' + esc(expect) + '</p></div>'
            + (d.exception ? '<p><strong>Exception:</strong> <code>' + esc(d.exception) + '</code></p>' : '')
            + renderFooterMeta(d);
        })
        .catch(function (err) { setError(outBot, err); });
    });
  });

  var outRl = document.getElementById('out-pipe-rl');
  function runRl(reset) {
    postJson('/demo/api/pipeline', { action: 'ratelimit', reset: !!reset })
      .then(function (d) {
        var pips = '<div class="rl-bar" aria-label="Rate limit quota">';
        for (var i = 1; i <= d.max_attempts; i++) {
          var cls = 'rl-pip';
          if (!d.allowed) { cls += ' is-blocked'; }
          else if (i <= d.attempts) { cls += ' is-used'; }
          pips += '<span class="' + cls + '"></span>';
        }
        pips += '</div>';

        var calloutCls = d.allowed ? 'callout callout-tip' : 'callout callout-warning';
        var title = d.reset
          ? '<span class="demo-tag demo-tag-ok">Counter reset</span> Quota cleared back to 0/' + esc(d.max_attempts) + '.'
          : d.allowed
            ? '<span class="demo-tag demo-tag-ok">HTTP 200 · Allowed</span> Hit <strong>' + esc(d.attempts) + '</strong> of <strong>' + esc(d.max_attempts) + '</strong> — <strong>' + esc(d.remaining) + '</strong> remaining in the ' + esc(d.decay_seconds) + 's window.'
            : '<span class="demo-tag demo-tag-warn">HTTP 429 · Throttled</span> Quota exceeded! Retry allowed in <strong>' + esc(d.retry_after) + 's</strong> (or click Reset counter).';

        outRl.innerHTML = '<div class="' + calloutCls + '">' + pips + '<p>' + title + '</p></div>'
          + (d.exception ? '<p><strong>Exception:</strong> <code>' + esc(d.exception) + '</code></p>' : '')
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
