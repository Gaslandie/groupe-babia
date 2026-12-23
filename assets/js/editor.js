(() => {
  const form = document.querySelector('form.editor');
  const dialog = document.querySelector('#preview');
  const fields = document.querySelector('#project-fields');
  const refresh = () => { fields.hidden = form.elements.kind.value === 'article'; };
  form.elements.kind.addEventListener('change', refresh);
  refresh();

  document.querySelectorAll('[data-prefix]').forEach(button => button.addEventListener('click', () => {
    const field = form.elements[button.parentElement.dataset.editor];
    const {selectionStart: start, selectionEnd: end, value} = field;
    const prefix = button.dataset.prefix;
    const text = value.slice(start, end) || 'Texte';
    const insert = prefix === '**' ? '**' + text + '**' :
      (start && value[start - 1] !== '\n' ? '\n' : '') + text.split('\n').map(line => prefix + line).join('\n');
    field.setRangeText(insert, start, end, 'end');
    field.focus();
  }));

  dialog.querySelector('button').addEventListener('click', () => dialog.close());
  document.querySelectorAll('[data-preview]').forEach(button => button.addEventListener('click', async () => {
    const error = document.getElementById('preview-error');
    error.textContent = '';
    if (!form.reportValidity()) return;
    const data = new FormData(form);
    const picture = data.get('cover_upload');
    data.delete('cover_upload');
    data.set('lang',button.dataset.preview);
    data.set('id',new URLSearchParams(location.search).get('id') || '0');
    button.disabled = true;
    try {
      const result = await fetch('apercu.php', {method:'POST',body:data});
      const html = await result.text();
      if (!result.ok || result.redirected) {
        error.textContent = result.status === 422 ? html : 'Aperçu indisponible. Vérifiez votre session.';
        return;
      }
      const doc = new DOMParser().parseFromString(html, 'text/html');
      doc.querySelectorAll('a').forEach(a => a.removeAttribute('href'));
      if (picture && picture.size) {
        if (picture.size > 3 * 1024 * 1024 || !['image/jpeg','image/png','image/webp'].includes(picture.type)) {
          error.textContent = 'Utilisez une image JPG, PNG ou WebP de 3 Mo maximum.';
          return;
        }
        const reader = new FileReader();
        const src = await new Promise((resolve,reject) => {
          reader.onload = () => resolve(reader.result);
          reader.onerror = reject;
          reader.readAsDataURL(picture);
        });
        const section = doc.querySelector('section.section');
        const image = section.querySelector('img') || doc.createElement('img');
        image.src = src;
        image.style.cssText = 'width:100%;max-height:620px;object-fit:contain';
        section.prepend(image);
      }
      dialog.querySelector('iframe').srcdoc = '<!doctype html>' + doc.documentElement.outerHTML;
      dialog.showModal();
    } catch {
      error.textContent = 'Aperçu indisponible. Vos modifications sont toujours dans le formulaire.';
    } finally { button.disabled = false; }
  }));
})();
