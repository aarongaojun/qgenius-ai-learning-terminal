(function () {
  function text(el, value) {
    if (el) el.textContent = value || '';
  }

  function copy(value, button) {
    var write = navigator.clipboard && navigator.clipboard.writeText
      ? navigator.clipboard.writeText(value || '')
      : new Promise(function (resolve) {
        var textarea = document.createElement('textarea');
        textarea.value = value || '';
        textarea.style.position = 'fixed';
        textarea.style.left = '-9999px';
        document.body.appendChild(textarea);
        textarea.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(textarea);
        resolve();
      });
    write.then(function () {
      if (button.classList.contains('qailt-icon-button')) {
        var oldTitle = button.getAttribute('title') || QAILT.i18n.copy;
        button.dataset.copied = 'true';
        button.setAttribute('title', QAILT.i18n.copied);
        button.setAttribute('aria-label', QAILT.i18n.copied);
        setTimeout(function () {
          button.dataset.copied = 'false';
          button.setAttribute('title', oldTitle);
          button.setAttribute('aria-label', oldTitle);
        }, 1200);
        return;
      }
      var old = button.textContent;
      button.textContent = QAILT.i18n.copied;
      setTimeout(function () { button.textContent = old; }, 1200);
    });
  }

  function closest(element, selector) {
    while (element && element !== document) {
      if (element.matches && element.matches(selector)) return element;
      element = element.parentNode;
    }
    return null;
  }

  function terminalRoot(element) {
    return closest(element, '.qailt-terminal');
  }

  function getInput(root) {
    if (root.qailtEditor && typeof root.qailtEditor.getValue === 'function') {
      return root.qailtEditor.getValue();
    }
    var input = root.querySelector('.qailt-input');
    return input ? input.value : '';
  }

  function setInput(root, value) {
    if (root.qailtEditor && typeof root.qailtEditor.setValue === 'function') {
      root.qailtEditor.setValue(value || '');
      return;
    }
    var input = root.querySelector('.qailt-input');
    if (input) input.value = value || '';
  }

  function maybeEnhanceEditor(root) {
    var input = root.querySelector('.qailt-input');
    if (!input || typeof window.CodeMirror === 'undefined') return;
    root.qailtEditor = window.CodeMirror.fromTextArea(input, {
      mode: root.dataset.editorMode || 'text',
      lineNumbers: true,
      lineWrapping: true,
      indentUnit: 4,
      tabSize: 4,
      viewportMargin: Infinity
    });
    root.qailtEditor.setSize('100%', input.style.minHeight || '420px');
  }

  function render(root, data) {
    var result = root.querySelector('.qailt-result');
    result.hidden = false;
    root.querySelectorAll('.qailt-safety').forEach(function (node) {
      node.remove();
    });
    var authActions = root.querySelector('.qailt-auth-actions');
    if (authActions) {
      authActions.hidden = true;
      authActions.innerHTML = '';
    }
    text(root.querySelector('.qailt-stdout'), data.simulated_stdout || '');
    text(root.querySelector('.qailt-stderr'), data.simulated_stderr || '');
    text(root.querySelector('.qailt-summary'), data.summary || '');
    text(root.querySelector('.qailt-feedback'), data.learning_feedback || '');
    text(root.querySelector('.qailt-next'), data.next_challenge ? '下一步建议：' + data.next_challenge : (data.hint ? '提示：' + data.hint : ''));
    text(root.querySelector('.qailt-confidence'), data.confidence ? 'Confidence: ' + data.confidence : '');

    var steps = root.querySelector('.qailt-steps');
    steps.innerHTML = '';
    if (Array.isArray(data.step_by_step_explanation)) {
      data.step_by_step_explanation.forEach(function (item) {
        var li = document.createElement('li');
        li.textContent = item;
        steps.appendChild(li);
      });
    }
    var correctedWrap = root.querySelector('.qailt-corrected-wrap');
    text(root.querySelector('.qailt-corrected'), data.corrected_example || '');
    if (correctedWrap) correctedWrap.hidden = !data.corrected_example;

    if (data.safety_note) {
      var note = document.createElement('div');
      note.className = 'qailt-safety';
      note.textContent = data.safety_note;
      root.querySelector('.qailt-next').appendChild(note);
    }
  }

  function addActionLink(container, url, label, primary) {
    if (!container || !url) return;
    var link = document.createElement('a');
    link.href = url;
    link.textContent = label;
    link.className = primary ? 'qailt-auth-link qailt-auth-primary' : 'qailt-auth-link';
    container.appendChild(link);
  }

  function friendlyError(error) {
    var code = error && error.code ? error.code : '';
    var data = error && error.data ? error.data : {};
    if (code === 'guests_disabled') {
      return {
        summary: '请登录后继续练习',
        feedback: '这个 AI 学习终端仅开放给注册用户使用。登录或注册后即可继续提交练习。',
        loginUrl: data.login_url || '',
        registerUrl: data.register_url || '',
        retry: false
      };
    }
    if (code === 'rate_limited') {
      return {
        summary: '操作太频繁了',
        feedback: '请稍等一分钟后再继续练习。',
        retry: true
      };
    }
    if (code === 'daily_limited') {
      return {
        summary: '今天的练习次数已用完',
        feedback: '你今天的练习次数已经达到上限，请明天再来继续练习。',
        retry: false
      };
    }
    if (code === 'input_too_long') {
      return {
        summary: '输入内容过长',
        feedback: '请缩短本次输入，或把内容拆成几次提交。',
        retry: false
      };
    }
    if (code === 'disabled_action') {
      return {
        summary: '当前操作不可用',
        feedback: '这个终端暂未开放该操作，请选择页面上可用的练习按钮。',
        retry: false
      };
    }
    if (code === 'terminal_not_found') {
      return {
        summary: '终端暂时不可用',
        feedback: '当前练习终端暂时不可用，请返回课程页面稍后再试。',
        retry: false
      };
    }
    if (code === 'bad_nonce') {
      return {
        summary: '页面状态已过期',
        feedback: '请刷新页面后再继续练习。',
        retry: false
      };
    }
    return {
      summary: '暂时无法完成本次请求',
      feedback: '请稍后再试；如果问题持续出现，请联系课程管理员。',
      retry: true
    };
  }

  function actionTitle(action) {
    var titles = {
      simulate_run: 'AI 解释',
      debug: '纠错反馈',
      explain: '代码解释',
      hint: '提示',
      next_challenge: '下一题',
      check_completion: '完成度检查'
    };
    return titles[action] || 'AI 解释';
  }

  function setBusy(root, busy) {
    root.querySelectorAll('.qailt-action, .qailt-copy-code, .qailt-reset, .qailt-reference-toggle, .qailt-retry').forEach(function (button) {
      button.disabled = busy;
    });
    root.classList.toggle('qailt-busy', busy);
  }

  function handleAction(root, button) {
    if (!root || !button || button.disabled) return;
    var retry = root.querySelector('.qailt-retry');
    if (retry) retry.hidden = true;
    run(root, button.dataset.action);
  }

  function handleCopy(root, control) {
    if (!root || !control) return;
    if (control.classList.contains('qailt-copy-code')) {
      copy(getInput(root), control);
      return;
    }
    if (control.classList.contains('qailt-copy-feedback')) {
      copy(root.querySelector('.qailt-result').innerText, control);
      return;
    }
    if (control.classList.contains('qailt-copy-output')) {
      copy((root.querySelector('.qailt-stdout').textContent || '') + '\n' + (root.querySelector('.qailt-stderr').textContent || ''), control);
      return;
    }
    if (control.classList.contains('qailt-copy-explanation')) {
      var parts = [
        root.querySelector('.qailt-summary').textContent || '',
        root.querySelector('.qailt-steps').innerText || '',
        root.querySelector('.qailt-feedback').textContent || '',
        root.querySelector('.qailt-corrected').textContent || '',
        root.querySelector('.qailt-next').textContent || ''
      ];
      copy(parts.filter(Boolean).join('\n\n'), control);
    }
  }

  function handleClick(event) {
    var target = event.target;
    var actionButton = closest(target, '.qailt-action');
    if (actionButton) {
      event.preventDefault();
      handleAction(terminalRoot(actionButton), actionButton);
      return;
    }
    var copyControl = closest(target, '.qailt-copy-code, .qailt-copy-feedback, .qailt-copy-output, .qailt-copy-explanation');
    if (copyControl) {
      event.preventDefault();
      handleCopy(terminalRoot(copyControl), copyControl);
      return;
    }
    var retry = closest(target, '.qailt-retry');
    if (retry) {
      event.preventDefault();
      var retryRoot = terminalRoot(retry);
      retry.hidden = true;
      run(retryRoot, retryRoot.dataset.lastAction || 'simulate_run');
      return;
    }
    var referenceToggle = closest(target, '.qailt-reference-toggle');
    if (referenceToggle) {
      event.preventDefault();
      var referenceRoot = terminalRoot(referenceToggle);
      var reference = referenceRoot.querySelector('.qailt-reference');
      if (reference) reference.hidden = !reference.hidden;
      return;
    }
    var reset = closest(target, '.qailt-reset');
    if (reset) {
      event.preventDefault();
      var resetRoot = terminalRoot(reset);
      setInput(resetRoot, resetRoot.dataset.defaultCode || '');
      resetRoot.querySelector('.qailt-result').hidden = true;
      var ref = resetRoot.querySelector('.qailt-reference');
      if (ref) ref.hidden = true;
    }
  }

  function handleKeydown(event) {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    var icon = closest(event.target, '.qailt-icon-button');
    if (!icon) return;
    event.preventDefault();
    handleCopy(terminalRoot(icon), icon);
  }

  function run(root, action) {
    if (!root) return;
    root.dataset.lastAction = action;
    var payload = {
      terminal_id: root.dataset.terminalId,
      action: action,
      user_input: getInput(root),
      lesson_id: root.dataset.lessonId || '',
      exercise_id: root.dataset.exerciseId || ''
    };
    setBusy(root, true);
    var summary = root.querySelector('.qailt-summary');
    text(root.querySelector('.qailt-explanation-title'), actionTitle(action));
    root.querySelector('.qailt-result').hidden = false;
    text(summary, QAILT.i18n.running);

    fetch(QAILT.restUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': QAILT.nonce
      },
      body: JSON.stringify(payload)
    })
      .then(function (response) {
        return response.json().then(function (json) {
          if (!response.ok) throw json;
          return json;
        });
      })
      .then(function (json) {
        render(root, json.data || {});
      })
      .catch(function (error) {
        var info = friendlyError(error);
        render(root, {
          confidence: 'low',
          simulated_stderr: '',
          summary: info.summary,
          step_by_step_explanation: [],
          learning_feedback: info.feedback
        });
        var authActions = root.querySelector('.qailt-auth-actions');
        if (authActions && (info.loginUrl || info.registerUrl)) {
          addActionLink(authActions, info.loginUrl, '登录', true);
          addActionLink(authActions, info.registerUrl, '注册', false);
          authActions.hidden = false;
        }
        var retry = root.querySelector('.qailt-retry');
        if (retry) retry.hidden = !info.retry;
      })
      .then(function () {
        setBusy(root, false);
      }, function () {
        setBusy(root, false);
      });
  }

  function init(root) {
    root.querySelectorAll('.qailt-action, .qailt-copy-code, .qailt-reset, .qailt-reference-toggle, .qailt-retry').forEach(function (button) {
      button.disabled = false;
    });
    try {
      maybeEnhanceEditor(root);
    } catch (error) {
      root.qailtEditor = null;
    }
  }

  function initAll() {
    document.querySelectorAll('.qailt-terminal').forEach(init);
  }

  document.addEventListener('click', handleClick);
  document.addEventListener('keydown', handleKeydown);

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})();
