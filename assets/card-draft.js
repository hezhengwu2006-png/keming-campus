(() => {
  function readDraft(key) {
    return JSON.parse(localStorage.getItem(key) || 'null');
  }

  const saved = document.querySelector('[data-saved-draft-key]');
  if (saved) {
    const {savedDraftKey: key, savedDraftToken: token} = saved.dataset;
    try {
      const draft = readDraft(key);
      if (draft && draft.token === token) localStorage.removeItem(key);
    } catch (error) {
      // 浏览器禁用本地存储时，生成结果仍可正常打开。
    }
  }

  const form = document.querySelector('#makeForm[data-draft-key]');
  if (!form) return;

  const key = form.dataset.draftKey;
  const revision = form.elements.namedItem('revision')?.value || '';
  const fields = ['name', 'student_no', 'class_name', 'major', 'motto'];
  const options = Array.from(form.querySelectorAll('input[name="theme"]'));
  const feedback = document.getElementById('draftFeedback');
  const status = document.getElementById('draftStatus');
  const discard = document.getElementById('discardDraft');
  const submittedToken = form.elements.namedItem('draft_token');

  function showStatus(message, canDiscard = true) {
    feedback.hidden = false;
    discard.hidden = !canDiscard;
    status.textContent = message;
  }

  try {
    const draft = readDraft(key);
    if (draft && draft.revision === revision && draft.values) {
      if (form.dataset.restoreDraft !== 'no') {
        for (const field of fields) {
          const input = form.elements.namedItem(field);
          const savedValue = draft.values[field];
          if (typeof savedValue === 'string') input.value = savedValue.slice(0, input.maxLength);
        }
        if (typeof draft.music === 'string' && /^(auto|[1-8]{8})\.(piano|chime|pluck)\.(76|96|120)$/.test(draft.music)) {
          form.elements.namedItem('music').value = draft.music;
        }
        if (form.dataset.usePageTheme !== 'yes') {
          const selected = options.find(option => !option.disabled && option.value === draft.theme);
          if (selected) selected.checked = true;
        }
        if (form.dataset.usePageDesign !== 'yes' && typeof draft.design === 'string') {
          const design = Array.from(form.querySelectorAll('input[name="design"]')).find(input => input.value === draft.design);
          if (design) design.checked = true;
        }
        form.elements.namedItem('motto').dispatchEvent(new Event('input'));
        showStatus('已恢复上次草稿');
      } else {
        showStatus('草稿已存到本机');
      }
    } else if (draft) {
      localStorage.removeItem(key);
    }
  } catch (error) {
    // 读取失败时保留服务端提供的表单内容。
  }

  function saveDraft() {
    const values = {};
    for (const field of fields) values[field] = form.elements.namedItem(field).value;
    const theme = options.find(option => option.checked && !option.disabled)?.value || '';
    const design = form.elements.namedItem('design').value;
    const token = Date.now().toString(36) + Math.random().toString(36).slice(2);
    try {
      localStorage.setItem(key, JSON.stringify({values, theme, design, revision, token, music:form.elements.namedItem('music').value}));
      submittedToken.value = token;
      if (status.textContent !== '草稿已存到本机') showStatus('草稿已存到本机');
    } catch (error) {
      submittedToken.value = '';
      showStatus('当前浏览器暂时无法保存草稿', false);
    }
  }

  form.addEventListener('input', (event) => {
    if (event.target === form || fields.includes(event.target.name) || ['theme', 'design', 'music'].includes(event.target.name)) saveDraft();
  });
  form.addEventListener('submit', (event) => {
    if (!event.defaultPrevented) saveDraft();
  });
  discard.addEventListener('click', () => {
    try {
      localStorage.removeItem(key);
      window.location.reload();
    } catch (error) {
      showStatus('当前浏览器暂时无法清除草稿');
    }
  });
})();
