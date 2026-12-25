(() => {
  const form = document.getElementById('publication');
  const dialog = document.getElementById('publicPreview');
  const message = dialog.querySelector('.preview-error');
  const publisher = window.CardPreview.bind([dialog]);
  dialog.addEventListener('close', () => publisher.cancel(true));
  document.getElementById('reviewPublication').addEventListener('click', async () => {
    const data = new FormData(form);
    data.delete('token');
    data.set('mode', 'publication');
    message.hidden = true;
    dialog.querySelector('.dialog-bottom').hidden = true;
    dialog.querySelector('.flip-stage').hidden = false;
    dialog.showModal();
    try {
      if (await publisher.draw(data)) dialog.querySelector('.dialog-bottom').hidden = false;
    } catch (error) {
      dialog.querySelector('.flip-stage').hidden = true;
      message.textContent = error.message;
      message.hidden = false;
    }
  });
})();
