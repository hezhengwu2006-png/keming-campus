(() => {
  'use strict';
  const node = id => document.getElementById(id);
  const form = node('makeForm');
  const picker = node('avatar');
  const dialog = node('cropDialog');
  const canvas = node('cropCanvas');
  const ctx = canvas.getContext('2d');
  const side = canvas.width;
  const slider = node('photoZoom');
  const accept = node('acceptPhoto');
  const clearOriginal = node('removeSaved');
  const thumb = node('portraitThumb');
  const warning = node('photoMessage');
  const showWarning = text => { warning.hidden = !text; warning.textContent = text; };
  node('avatarPick').addEventListener('click', () => picker.click());
  // 缺少文件替换接口的旧版 WebView 仍可走服务端居中裁剪。
  try {
    const support = new DataTransfer();
    const probe = document.createElement('input');
    probe.type = 'file';
    probe.files = support.files;
    if (!ctx || !dialog.showModal) throw new Error();
  } catch (error) {
    picker.addEventListener('change', () => {
      showWarning(picker.files.length ? '将自动居中裁剪头像。' : '');
      form.dispatchEvent(new Event('photochange'));
    });
    return;
  }

  const result = document.createElement('input');
  result.type = 'file';
  result.name = 'avatar';
  result.hidden = true;
  picker.removeAttribute('name');
  form.appendChild(result);
  picker.addEventListener('input', event => event.stopPropagation());
  let original;
  let cropSource;
  let saved;
  let crop;
  let position = null;
  let dragging = null;
  let objectUrl = '';
  let job = 0;

  function draw() {
    const horizontal = position.turns % 2 === 0;
    const scale = (side / Math.min(crop.naturalWidth, crop.naturalHeight)) * position.zoom;
    const w = crop.naturalWidth * scale;
    const h = crop.naturalHeight * scale;
    const maxX = Math.max(0, ((horizontal ? w : h) - side) / 2);
    const maxY = Math.max(0, ((horizontal ? h : w) - side) / 2);
    position.x = Math.max(-maxX, Math.min(maxX, position.x));
    position.y = Math.max(-maxY, Math.min(maxY, position.y));
    ctx.fillStyle = '#f5f6f2';
    ctx.fillRect(0, 0, side, side);
    ctx.save();
    ctx.translate(side / 2 + position.x, side / 2 + position.y);
    ctx.rotate(position.turns * Math.PI / 2);
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(crop, -w / 2, -h / 2, w, h);
    ctx.restore();
  }
  function open(image, file, initial) {
    crop = image;
    cropSource = file;
    position = initial ? {...initial} : {turns: 0, zoom: 1, x: 0, y: 0};
    slider.value = position.zoom;
    showWarning('');
    accept.disabled = false;
    draw();
    dialog.showModal();
  }
  function update(announce = true) {
    if (objectUrl) URL.revokeObjectURL(objectUrl);
    const file = result.files[0];
    thumb.hidden = !file;
    node('recrop').hidden = node('removePhoto').hidden = !file;
    if (clearOriginal) clearOriginal.parentElement.hidden = !!file;
    if (file) {
      objectUrl = URL.createObjectURL(file);
      thumb.src = objectUrl;
    } else {
      objectUrl = '';
      thumb.removeAttribute('src');
    }
    node('avatarPick').textContent = (file || clearOriginal) ? '更换头像' : '上传头像';
    if (announce) form.dispatchEvent(new Event('photochange'));
  }
  // 历史只引用页面内的原文件和裁剪结果，不长期保留解码后的大图。
  form.portraitHistory = {
    read: () => original ? { original, saved, file: result.files[0] } : null,
    restore(snapshot) {
      job++;
      original = snapshot?.original;
      saved = snapshot?.saved;
      const transfer = new DataTransfer();
      if (snapshot) transfer.items.add(snapshot.file);
      result.files = transfer.files;
      showWarning('');
      update(false);
    }
  };
  async function prepare(file, initial) {
    if (!file) return;
    const current = ++job;
    if (!['image/jpeg','image/png','image/gif'].includes(file.type)) return showWarning('请选择 JPG、PNG 或 GIF 图片。');
    if (file.size > 2097152) return showWarning('头像超过 2 MB，请选择更小的图片。');
    const url = URL.createObjectURL(file);
    try {
      const image = new Image();
      image.src = url;
      await image.decode();
      if (current !== job) return;
      if (image.naturalWidth * image.naturalHeight > 32000000) return showWarning('请先缩小照片尺寸。');
      open(image, file, initial);
    } catch (error) {
      showWarning('无法读取这张照片，请重新选择。');
    } finally {
      URL.revokeObjectURL(url);
    }
  }
  picker.addEventListener('change', () => {
    const file = picker.files[0];
    picker.value = '';
    prepare(file);
  });
  canvas.addEventListener('pointerdown', event => {
    if (!event.isPrimary) return;
    dragging = [event.clientX, event.clientY];
    canvas.setPointerCapture(event.pointerId);
  });
  canvas.addEventListener('pointermove', event => {
    if (!dragging || !event.isPrimary) return;
    const ratio = side / canvas.getBoundingClientRect().width;
    position.x += (event.clientX - dragging[0]) * ratio;
    position.y += (event.clientY - dragging[1]) * ratio;
    dragging = [event.clientX, event.clientY];
    draw();
  });
  canvas.addEventListener('lostpointercapture', () => { dragging = null; });
  canvas.addEventListener('keydown', event => {
    const deltas = {ArrowLeft:[-8,0], ArrowRight:[8,0], ArrowUp:[0,-8], ArrowDown:[0,8]};
    if (!(event.key in deltas)) return;
    event.preventDefault();
    position.x += deltas[event.key][0];
    position.y += deltas[event.key][1];
    draw();
  });
  slider.addEventListener('input', () => {
    const next = Number(slider.value);
    position.x *= next / position.zoom;
    position.y *= next / position.zoom;
    position.zoom = next;
    draw();
  });
  node('rotatePhoto').addEventListener('click', () => {
    position.turns = (position.turns + 1) % 4;
    [position.x, position.y] = [-position.y, position.x];
    draw();
  });
  node('recrop').addEventListener('click', () => prepare(original, saved));
  node('removePhoto').addEventListener('click', () => {
    job++;
    original = saved = null;
    result.value = '';
    showWarning('');
    update();
  });
  dialog.addEventListener('close', () => { job++; crop = cropSource = null; });
  accept.addEventListener('click', () => {
    const current = ++job;
    accept.disabled = true;
    const coords = {...position};
    canvas.toBlob(blob => {
      if (!dialog.open || job !== current) return;
      if (!blob) {
        dialog.close();
        showWarning('头像生成失败，请重新选择。');
        return;
      }
      const transfer = new DataTransfer();
      transfer.items.add(new File([blob], 'portrait.jpg', {type: blob.type}));
      result.files = transfer.files;
      original = cropSource;
      saved = coords;
      dialog.close();
      update();
    }, 'image/jpeg', 0.94);
  });
})();
