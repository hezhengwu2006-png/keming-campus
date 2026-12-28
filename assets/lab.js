(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const form = $('settings');
    const buttons = [...$('steps').querySelectorAll('button')];
    const status = $('status');
    const play = $('play');
    const controls = [play, $('seek'), $('flip'), $('guide'), ...buttons];
    const initialStatus = status.textContent;
    let batch, step = 8, back = false, timer, delay, serial = 0, photoURL, photoFile;
    let rendering = false, queued;
    let previousName = $('name').value;

    function highlight(snippet) {
        const tokens = /(\$\w+|\b(?:if|else|elseif|while|foreach|for|return|break|try|finally|throw|new|true|false|null|[a-z_]+(?=\())\b|\b\d+(?:\.\d+)?\b)/gi;
        const code = $('code');
        $('file').textContent = snippet.file + ' · L' + snippet.line;
        $('func').textContent = snippet.function + '()';
        code.replaceChildren();
        snippet.code.split(tokens).forEach((word, i) => {
            if (i % 2 === 0) { code.append(word); return; }
            const piece = document.createElement('span');
            piece.className = word.startsWith('$') ? 'var' : /^\d/.test(word) ? 'num' : 'kw';
            piece.textContent = word;
            code.append(piece);
        });
        code.parentNode.scrollTop = 0;
    }

    function lessons(data) {
        const hills = data.design === 'hills';
        const layout = data.layout;
        return [
            ['从一张空画布开始', 'GD 分配 1,500 × 900 个真彩像素。尚未填色时，像素的红、绿、蓝分量都为零，画布呈纯黑色。'],
            ['逐行混合颜色', hills ? '先把浅青色过渡到纸白，再从雾色过渡到湖水的深青色。两段渐变的交界就是水岸。'
                : '沿纵轴计算每行的进度，按相同比例混合起点和终点的红、绿、蓝分量，铺出夜空。'],
            hills ? ['让山峦自然起伏', '把山脊线反复对半切分，随机改变中点的高度。固定随机种子，每次重画都能保留原来的山形。']
                : ['让轨道绕过行星', '将椭圆上的点旋转后连成线。先画后半环，再画行星和前半环，产生遮挡与纵深。'],
            data.portrait ? ['把方图裁成圆形', '先居中裁图并放大至 ' + data.zoom + ' 倍。以圆心为原点，只保留距离不超过 70 像素的点。试着拖动头像滑杆。']
                : ['关闭头像图层', '跳过头像处理，姓名起点向左移动 177 像素。重新勾选头像，观察版面如何改变。'],
            ['让姓名自动适配', '从 ' + (hills ? 85 : 71) + ' pt 开始测量，超宽就缩小 1 pt。当前 ' + layout.size + ' pt，实际宽度 ' + layout.width + ' px，排版上限 ' + layout.limit + ' px。'],
            ['排列专业与寄语', '先测量专业与班级的总宽度。若缩至 18 pt 仍需紧排，就拆为两行，同时下移学号，避免文字重叠。'],
            data.barcode ? ['在背面绘制条形码', '按 Code 39 规则将示例学号拆成宽窄条和空隙，放在右下角。两面缩为 900 × 540，并加试用水印。']
                : ['关闭背面条形码', '本次跳过 Code 39 编码。文字学号仍然可见，分享前请检查信息。两面缩小后都带有试用水印。'],
            ['编码双面名片', '将正背面分别编码为无损 PNG，共 ' + (data.bytes / 1024).toFixed(1) + ' KiB。点击播放重看八步，或调整下方参数重新绘制。'],
        ];
    }

    function show(n, showBack = n === 7) {
        if (!batch) return;
        step = n;
        back = showBack;
        $('seek').value = n;
        $('seek').setAttribute('aria-valuetext', '第 ' + n + ' 步，' + buttons[n - 1].textContent);
        buttons.forEach((btn, i) => btn.setAttribute('aria-current', n === i + 1 ? 'step' : 'false'));
        $('stepNo').textContent = '第 ' + n + ' 步，共 ' + buttons.length + ' 步';
        $('time').textContent = batch.ms[n - 1].toFixed(2) + ' ms';
        [$('title').textContent, $('note').textContent] = lessons(batch)[n - 1];
        highlight(batch.sources[n - 1]);
        $('resolution').textContent = n < 7 ? '1500 × 900' : '900 × 540';
        $('flip').querySelector('span').textContent = back ? '看正面' : '看背面';
        $('picture').src = n === 8 && back ? batch.back : batch.frames[n - 1];
        $('picture').alt = '第 ' + n + ' 步，' + $('title').textContent + (back ? '，背面' : '，正面');
        $('picture').hidden = false;
        $('guides').className = back && batch.barcode ? 'code-stage' :
            (n === 4 && batch.portrait ? 'crop-stage' : n === 5 ? 'name-stage' + (batch.portrait ? ' portrait' : '') : '');
        const side = back ? '背面' : '正面';
        $('save').textContent = '保存' + side + ' PNG';
        $('save').download = '实验名片-' + side + '.png';
        $('save').href = back ? batch.back : batch.frames[7];
    }

    function stop() {
        clearInterval(timer);
        timer = null;
        play.title = step < 8 ? '继续播放' : '从头播放';
        play.setAttribute('aria-label', play.title);
        play.querySelector('path').setAttribute('d', 'M6 4 20 12 6 20Z');
    }

    play.onclick = () => {
        if (timer) { stop(); return; }
        if (step === 8) show(1);
        play.title = '暂停播放';
        play.setAttribute('aria-label', play.title);
        play.querySelector('path').setAttribute('d', 'M6 4h4v16H6zM14 4h4v16h-4z');
        timer = setInterval(() => {
            show(step + 1);
            if (step === 8) stop();
        }, 1800);
    };
    buttons.forEach(btn => btn.onclick = () => { show(+btn.dataset.n); stop(); });
    $('seek').oninput = event => { show(+event.target.value); stop(); };
    $('flip').onclick = () => { show(8, !back); stop(); };
    $('guide').onclick = () => {
        $('guides').hidden = !$('guides').hidden;
        $('guide').setAttribute('aria-pressed', String(!$('guides').hidden));
        $('guide').textContent = $('guides').hidden ? '显示辅助线' : '隐藏辅助线';
    };
    $('screen').hidden = !document.fullscreenEnabled;
    $('screen').onclick = async () => {
        try {
            if (document.fullscreenElement) await document.exitFullscreen();
            else await document.documentElement.requestFullscreen();
        } catch { status.textContent = '无法切换全屏，请使用浏览器的全屏功能。'; }
    };

    function message(text, bad = false) {
        status.textContent = text;
        status.classList.toggle('error', bad);
    }

    function schedule(next, wait = 0) {
        stop();
        clearTimeout(delay);
        const id = ++serial;
        const portrait = $('showPortrait').checked;
        $('portrait').value = !portrait ? 'none' : photoURL ? 'custom' : 'sky';
        $('zoom').disabled = !portrait;
        $('scale').textContent = Number($('zoom').value).toFixed(1) + '×';
        controls.forEach(el => el.disabled = true);
        if (batch) $('picture').parentNode.setAttribute('aria-busy', 'true');
        $('save').removeAttribute('href');
        $('save').setAttribute('aria-disabled', 'true');
        message('正在本机重新绘制…');
        // 内置 PHP 串行工作。连续拖动时只补绘最后一次变更。
        queued = null;
        async function render() {
            if (rendering) { queued = render; return; }
            rendering = true;
            const request = new FormData(form);
            if (portrait && photoFile) request.set('avatar', photoFile);
            else request.delete('avatar');
            try {
                const response = await fetch('lab.php', {method:'POST', body:request});
                if (id !== serial) return;
                const result = await response.json();
                if (id !== serial) return;
                if (!response.ok || result.error) throw new Error(result.error || '绘图失败，请重试。');
                batch = {...result, portrait, zoom:$('scale').textContent.slice(0, -1), design:request.get('design'), barcode:request.has('barcode')};
                $('total').textContent = result.ms.reduce((a,b) => a + b, 0).toFixed(1);
                $('memory').textContent = (result.peak / 1048576).toFixed(2);
                $('size').textContent = result.layout.size;
                $('loading').hidden = true;
                message(initialStatus);
                controls.forEach(el => el.disabled = false);
                $('save').removeAttribute('aria-disabled');
                show(next);
                stop();
            } catch (err) {
                if (id !== serial) return;
                message(err instanceof TypeError || err instanceof SyntaxError ? '无法连接工作台，请检查启动窗口，再点击重置。' : err.message, true);
                $('loading').hidden = true;
                $('picture').hidden = true;
                $('guides').hidden = true;
                $('guide').setAttribute('aria-pressed', 'false');
                $('guide').textContent = '显示辅助线';
                $('title').textContent = '绘制未完成';
                $('note').textContent = status.textContent;
                $('code').textContent = '';
                for (const key of ['total','memory','size','time','func','file']) $(key).textContent = '—';
            } finally {
                if (id === serial) $('picture').parentNode.removeAttribute('aria-busy');
                rendering = false;
                const latest = queued;
                queued = null;
                if (latest) latest();
            }
        }
        delay = setTimeout(render, wait);
    }

    form.addEventListener('submit', event => event.preventDefault());
    form.querySelectorAll('[name=design]').forEach(el => el.onchange = () => schedule(8));
    $('name').oninput = event => {
        if (event.isComposing) return;
        $('long').textContent = '试试长姓名';
        schedule(5, 330);
    };
    $('name').oncompositionend = () => $('name').oninput({});
    $('long').onclick = () => {
        const undo = $('long').textContent === '恢复姓名';
        if (!undo) previousName = $('name').value;
        $('name').value = undo ? previousName : '欧阳星河与月光';
        $('long').textContent = undo ? '试试长姓名' : '恢复姓名';
        schedule(5);
    };
    function clearPhoto() {
        if (photoURL) URL.revokeObjectURL(photoURL);
        photoURL = null;
        photoFile = null;
        $('thumb').src = 'assets/sky.jpg';
    }
    $('avatar').onchange = event => {
        const file = event.target.files[0];
        if (file && file.size > 2 * 1024 * 1024) {
            event.target.value = '';
            message('头像超过 2 MB，请裁剪后再试。', true);
            return;
        }
        clearPhoto();
        if (file) {
            photoFile = file;
            photoURL = URL.createObjectURL(file);
            $('thumb').src = photoURL;
            $('showPortrait').checked = true;
        }
        schedule(4);
    };
    $('zoom').oninput = () => schedule(4, 220);
    $('showPortrait').onchange = () => schedule(4);
    $('barcode').onchange = () => schedule(7);
    form.onreset = () => {
        clearPhoto();
        $('long').textContent = '试试长姓名';
        if (!$('guides').hidden) $('guide').click();
        setTimeout(() => schedule(8), 0);
    };
    schedule(8);
})();
