/* global iPressedCampaigns, qrcode */
(() => {
    'use strict';
    const config = iPressedCampaigns;
    const text = config.text;
    const $ = (id) => document.getElementById(id);
    const message = (value, error = false) => {
        const target = $('ipc-message');
        if (!target) return;
        target.className = `notice ${error ? 'notice-error' : 'notice-success'} inline`;
        const p = document.createElement('p');
        p.textContent = value;
        target.replaceChildren(p);
    };
    async function request(operation, data = new FormData()) {
        data.set('action', 'ipressed_campaigns');
        data.set('operation', operation);
        data.set('nonce', config.nonce);
        const response = await fetch(config.ajax, { method: 'POST', credentials: 'same-origin', body: data });
        let result;
        try { result = await response.json(); } catch { throw new Error(text.error); }
        if (!response.ok || !result.success) throw new Error(result.data?.message || text.error);
        return result.data;
    }
    async function copy(value) {
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(value);
            } else {
                const box = document.createElement('textarea');
                box.value = value;
                box.style.position = 'fixed';
                box.style.top = '-1000px';
                document.body.append(box);
                box.select();
                const done = document.execCommand('copy');
                box.remove();
                if (!done) throw new Error();
            }
            message(text.copied);
        } catch {
            message(text.copyFailed, true);
            window.prompt(text.copyFailed, value);
        }
    }
    const qrBlobs = new WeakMap();
    function renderQr(url, container, pngLink, svgLink) {
        for (const old of qrBlobs.get(container) || []) URL.revokeObjectURL(old);
        qrBlobs.delete(container);
        container.replaceChildren();
        pngLink.hidden = true;
        svgLink.hidden = true;
        pngLink.removeAttribute('href');
        svgLink.removeAttribute('href');
        // Encode UTF-8 locally. No remote QR API, font, image or CDN is used.
        qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];
        const qr = qrcode(0, 'M');
        qr.addData(url, 'Byte');
        qr.make();
        const count = qr.getModuleCount();
        const side = count + 8;
        const size = Number(config.qrSize);
        // Round every edge independently to keep PNG modules sharp at the selected dimensions.
        const canvas = document.createElement('canvas');
        canvas.width = size;
        canvas.height = size;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, size, size);
        ctx.fillStyle = '#000';
        let path = '';
        for (let y = 0; y < count; y++) {
            for (let x = 0; x < count; x++) {
                if (!qr.isDark(y, x)) continue;
                path += `M${x + 4} ${y + 4}h1v1h-1z`;
                const left = Math.round((x + 4) * size / side);
                const top = Math.round((y + 4) * size / side);
                ctx.fillRect(left, top, Math.round((x + 5) * size / side) - left, Math.round((y + 5) * size / side) - top);
            }
        }
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', text.qr);
        container.append(canvas);
        const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 ${side} ${side}" shape-rendering="crispEdges"><rect width="${side}" height="${side}" fill="#fff"/><path d="${path}" fill="#000"/></svg>`;
        const blob = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' }));
        qrBlobs.set(container, [blob]);
        svgLink.href = blob;
        svgLink.hidden = false;
        pngLink.href = canvas.toDataURL('image/png');
        pngLink.hidden = false;
    }
    const form = $('ipc-generator');
    if (form) {
        let generated = null;
        let snapshot = '';
        let revision = 0;
        let busy = false;
        const signature = () => JSON.stringify([...new FormData(form)].filter(([key]) => !['id', 'search'].includes(key)));
        const invalidate = (event) => {
            if (event.target.name === 'search') return;
            revision++;
            generated = null;
            $('ipc-save').disabled = true;
            // Hide previous URLs and QR codes so stale artwork cannot be downloaded by mistake.
            $('ipc-output').hidden = true;
        };
        form.addEventListener('input', invalidate);
        form.addEventListener('change', invalidate);
        $('ipc-channel').addEventListener('change', () => {
            const selected = $('ipc-promotion').value;
            const allowed = config.options[$('ipc-channel').value];
            $('ipc-promotion').replaceChildren(...allowed.map((key) => new Option(config.promotions[key], key)));
            if (allowed.includes(selected)) $('ipc-promotion').value = selected;
        });
        const display = (result, saved) => {
            $('ipc-output').hidden = false;
            $('ipc-tracking').value = result.tracking;
            $('ipc-open').href = result.tracking;
            $('ipc-identifier').textContent = result.campaign;
            $('ipc-short-output').hidden = !result.short;
            $('ipc-short-url').value = result.short;
            $('ipc-short-notice').textContent = result.short ? (saved ? (result.enabled ? text.active : text.disabled) : text.unsaved) : '';
            $('ipc-save').disabled = false;
            $('ipc-save').textContent = Number(result.id) ? text.update : text.save;
            try { renderQr(result.short || result.tracking, $('ipc-qr'), $('ipc-png'), $('ipc-svg')); }
            catch { message(text.qrError, true); }
        };
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (busy) return;
            busy = true;
            const button = form.querySelector('[type=submit]');
            const label = button.textContent;
            const before = signature();
            const sequence = revision;
            button.disabled = true;
            button.textContent = text.working;
            try {
                const result = await request('preview', new FormData(form));
                if (before !== signature() || sequence !== revision) throw new Error(text.stale);
                generated = result;
                snapshot = before;
                display(result, false);
            } catch (error) { message(error.message, true); }
            finally { busy = false; button.disabled = false; button.textContent = label; }
        });
        $('ipc-save').addEventListener('click', async () => {
            if (busy) return;
            if (!generated || snapshot !== signature()) { message(text.stale, true); return; }
            busy = true;
            const button = $('ipc-save');
            button.disabled = true;
            button.textContent = text.saving;
            const before = signature();
            try {
                const result = await request('save', new FormData(form));
                form.elements.id.value = result.id;
                // Repeated saves update the same row; never create a second campaign accidentally.
                const url = new URL(window.location.href);
                url.searchParams.set('edit', result.id);
                window.history.replaceState(null, '', url);
                if (before !== signature()) { generated = null; message(text.saved + ' ' + text.stale); return; }
                generated = result;
                snapshot = signature();
                display(result, true);
                message(text.saved);
            } catch (error) { button.disabled = false; message(error.message, true); }
            finally { busy = false; button.textContent = Number(form.elements.id.value) ? text.update : text.save; }
        });
        $('ipc-copy').addEventListener('click', () => copy($('ipc-tracking').value));
        $('ipc-copy-short').addEventListener('click', () => copy($('ipc-short-url').value));
        $('ipc-suggest').addEventListener('click', async () => {
            const button = $('ipc-suggest');
            button.disabled = true;
            try {
                const data = new FormData();
                data.set('name', form.elements.name.value);
                data.set('channel', form.elements.channel.value);
                const before = `${form.elements.name.value}|${form.elements.channel.value}`;
                const result = await request('suggest', data);
                if (before !== `${form.elements.name.value}|${form.elements.channel.value}`) return;
                form.elements.slug.value = result.slug;
                form.elements.slug.dispatchEvent(new Event('input', { bubbles: true }));
            } catch (error) { message(error.message, true); }
            finally { button.disabled = false; }
        });
        let searchSequence = 0;
        $('ipc-find').addEventListener('click', async () => {
            const sequence = ++searchSequence;
            const data = new FormData();
            data.set('search', $('ipc-search').value);
            $('ipc-search-status').textContent = text.working;
            $('ipc-results').hidden = true;
            try {
                const results = await request('search', data);
                if (sequence !== searchSequence) return;
                $('ipc-search-status').textContent = results.length ? '' : text.noResults;
                $('ipc-results').replaceChildren(new Option(text.choose, ''), ...results.map((item) => new Option(item.title, item.url)));
                $('ipc-results').hidden = !results.length;
            } catch (error) { $('ipc-search-status').textContent = error.message; }
        });
        $('ipc-results').addEventListener('change', () => {
            if (!$('ipc-results').value) return;
            form.elements.destination.value = $('ipc-results').value;
            form.elements.destination.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }
    document.querySelectorAll('.ipc-copy-row').forEach((button) => button.addEventListener('click', () => copy(button.dataset.url)));
    document.querySelectorAll('.ipc-delete').forEach((item) => item.addEventListener('submit', (event) => { if (!window.confirm(text.delete)) event.preventDefault(); }));
    document.querySelectorAll('.ipc-row-qr').forEach((button) => button.addEventListener('click', () => {
        try {
            renderQr(button.dataset.url, $('ipc-dialog-qr'), $('ipc-dialog-png'), $('ipc-dialog-svg'));
            $('ipc-qr-dialog').showModal();
        } catch { message(text.qrError, true); }
    }));
})();
