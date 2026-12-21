jQuery(function ($) {
    const form = document.getElementById('aq-room-editor-form');
    if (!form) return;
    const root = form.closest('.aq-editor');
    const tabs = [...root.querySelectorAll('[data-aq-tab]')];
    const cover = root.querySelector('#aq-editor-cover');
    const gallery = $('#aq-gallery-rows');
    const live = root.querySelector('#aq-editor-live');
    const imagePreview = root.querySelector('#aq-editor-cover-preview');
    let dirty = false;
    let submitting = false;
    function selectTab(key, focus = false) {
        tabs.forEach(tab => {
            const active = tab.dataset.aqTab === key;
            tab.setAttribute('aria-selected', String(active)); tab.tabIndex = active ? 0 : -1;
            root.querySelector('#' + tab.getAttribute('aria-controls')).hidden = !active;
            if (active && focus) tab.focus();
        });
    }
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => selectTab(tab.dataset.aqTab));
        tab.addEventListener('keydown', event => {
            let next;
            if (['ArrowDown', 'ArrowRight'].includes(event.key)) next = (index + 1) % tabs.length;
            if (['ArrowUp', 'ArrowLeft'].includes(event.key)) next = (index + tabs.length - 1) % tabs.length;
            if (event.key === 'Home') next = 0;
            if (event.key === 'End') next = tabs.length - 1;
            if (next !== undefined) { event.preventDefault(); selectTab(tabs[next].dataset.aqTab, true); }
        });
    });
    root.querySelector('.aq-go-photos').addEventListener('click', () => selectTab('photos', true));
    function ids() { return new Set([...gallery[0].querySelectorAll('input[name$="[id]"]')].map(input => input.value)); }
    let previousIds = ids();
    function refreshCover(updateImage = false) {
        let selectedImage;
        gallery.find('.aq-photo').each(function () {
            const selected = $(this).find('input[name$="[id]"]').val() === cover.value && cover.value !== '0';
            $(this).toggleClass('is-cover', selected).find('.aq-set-cover').attr('aria-pressed', String(selected)).text(selected ? 'Fotografie principală' : 'Alege ca principală');
            if (selected) selectedImage = $(this).find('.aq-photo-preview img')[0];
        });
        if (updateImage) {
            imagePreview.replaceChildren();
            if (selectedImage) { const image = selectedImage.cloneNode(); image.alt = 'Fotografie principală'; imagePreview.append(image); }
            else { const text = document.createElement('p'); text.className = 'aq-editor-help'; text.textContent = 'Alege o fotografie din galeria proprie.'; imagePreview.append(text); }
        }
    }
    gallery.on('click', '.aq-set-cover', function () {
        cover.value = $(this).closest('.aq-photo').find('input[name$="[id]"]').val();
        dirty = true; refreshCover(true); live.textContent = 'Fotografia principală este aleasă. Salvează pentru a păstra modificarea.';
    });
    gallery.on('aq:gallerychange', () => {
        const nextIds = ids();
        if (previousIds.has(cover.value) && !nextIds.has(cover.value)) { cover.value = '0'; refreshCover(true); }
        else refreshCover();
        previousIds = nextIds; dirty = true;
    });
    root.querySelector('.aq-clear-cover').addEventListener('click', () => { cover.value = '0'; dirty = true; refreshCover(true); live.textContent = 'Fotografia principală va fi eliminată la salvare.'; });
    form.addEventListener('input', () => { dirty = true; });
    form.addEventListener('change', () => { dirty = true; });
    form.addEventListener('invalid', event => {
        const panel = event.target.closest('[role=tabpanel]');
        if (panel) selectTab(panel.id.replace('aq-panel-', ''));
    }, true);
    form.addEventListener('submit', () => { submitting = true; });
    window.addEventListener('beforeunload', event => { if (dirty && !submitting) { event.preventDefault(); event.returnValue = ''; } });
    refreshCover();

    const dialog = root.querySelector('#aq-editor-preview');
    const selector = root.querySelector('#aq-preview-room');
    const images = root.querySelector('#aq-preview-images');
    const previewData = JSON.parse(root.querySelector('#aq-editor-preview-data').textContent);
    function showImages() {
        const room = previewData.rooms.find(item => String(item.id) === selector.value);
        images.replaceChildren();
        images.className = '';
        let photos = room ? room.images : [];
        if (room && room.id === previewData.current) {
            photos = [...gallery[0].querySelectorAll('.aq-photo')].filter(row => row.querySelector('input[type=checkbox]').checked && row.querySelector('input[name$="[alt]"]').value.trim()).map(row => ({id: Number(row.querySelector('input[name$="[id]"]').value), src: row.querySelector('.aq-photo-preview img')?.src, alt: row.querySelector('input[name$="[alt]"]').value})).filter(photo => photo.src);
            photos.sort((a, b) => Number(b.id === Number(cover.value)) - Number(a.id === Number(cover.value)));
        }
        if (!photos.length) { const empty = document.createElement('p'); empty.className = 'aq-preview-empty'; empty.textContent = 'Nu există fotografii proprii selectate pentru afișare în această galerie.'; images.append(empty); return; }
        images.className = 'aq-preview-gallery';
        photos.forEach(photo => { const image = document.createElement('img'); image.src = photo.src; image.alt = photo.alt; images.append(image); });
    }
    root.querySelector('.aq-open-preview').addEventListener('click', () => {
        selector.replaceChildren();
        const category = form.querySelector('[name="aq[type_id]"]');
        const changedCategory = category && category.value !== String(previewData.categoryId);
        root.querySelector('#aq-preview-title').textContent = previewData.physical ? (category?.selectedOptions[0]?.textContent || previewData.title) : form.elements.post_title.value;
        previewData.rooms.filter(room => !changedCategory || room.id === previewData.current).forEach(room => { const option = document.createElement('option'); option.value = room.id; option.textContent = room.label; selector.append(option); });
        selector.value = String(previewData.current); showImages(); dialog.showModal();
    });
    selector.addEventListener('change', showImages);
    root.querySelector('.aq-close-preview').addEventListener('click', () => dialog.close());
    if (root.querySelector('[role=alert]') && root.querySelector('#aq-panel-photos:not([hidden])')) {
        gallery.find('.aq-photo').each(function () {
            const checkbox = this.querySelector('input[type=checkbox]');
            const alt = this.querySelector('input[name$="[alt]"]');
            if (checkbox.checked && !alt.value.trim()) { this.querySelector('details').open = true; alt.setAttribute('aria-invalid', 'true'); }
        });
    }
});
