document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('.aq-channel'); if (!root) return;
    const tabs = [...root.querySelectorAll('[data-channel-tab]')];
    const forms = [...root.querySelectorAll('form')]; let dirty = false, submitting = false;
    function show(key, focus = false) {
        tabs.forEach(tab => { const active = tab.dataset.channelTab === key; tab.setAttribute('aria-selected', String(active)); tab.tabIndex = active ? 0 : -1; root.querySelector('#' + tab.getAttribute('aria-controls')).hidden = !active; if (active && focus) tab.focus(); });
        root.querySelector('.aq-channel-mapping-footer').hidden = !['categories', 'physical'].includes(key);
        if (['categories', 'physical'].includes(key)) root.querySelector('[name="mapping_scope"]').value = key;
    }
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => show(tab.dataset.channelTab));
        tab.addEventListener('keydown', event => { let next; if (['ArrowDown', 'ArrowRight'].includes(event.key)) next = (index + 1) % tabs.length; if (['ArrowUp', 'ArrowLeft'].includes(event.key)) next = (index + tabs.length - 1) % tabs.length; if (event.key === 'Home') next = 0; if (event.key === 'End') next = tabs.length - 1; if (next !== undefined) { event.preventDefault(); show(tabs[next].dataset.channelTab, true); } });
    });
    root.querySelectorAll('[data-channel-open]').forEach(button => button.addEventListener('click', () => show(button.dataset.channelOpen, true)));
    root.querySelectorAll('[data-channel-offer]').forEach(select => {
        const category = select.closest('[data-channel-category]');
        const id = category.querySelector('[name$="[representative_id]"]');
        const rate = category.querySelector('[name$="[rate_id]"]');
        const confirmed = category.querySelector('[name$="[confirmed]"]');
        const initial = { id: id.value, rate: rate.value };
        select.addEventListener('change', () => {
            const option = select.selectedOptions[0];
            id.value = option.dataset.offerId ?? initial.id;
            rate.value = option.dataset.rateId ?? initial.rate;
            id.readOnly = rate.readOnly = select.value !== '';
            confirmed.checked = false;
            root.querySelector('[name="confirm_mapping"]').checked = false;
        });
    });
    root.addEventListener('input', event => { if (event.target.form?.id !== 'aq-channel-read-form') dirty = true; });
    root.addEventListener('change', event => { if (event.target.form?.id !== 'aq-channel-read-form') dirty = true; });
    root.addEventListener('invalid', event => { const panel = event.target.closest('[role=tabpanel]'); if (panel) show(panel.id.replace('aq-channel-panel-', '')); }, true);
    forms.forEach(form => form.addEventListener('submit', event => {
        if (form.id === 'aq-channel-read-form' && dirty && !window.confirm('Există modificări nesalvate. Verificarea folosește numai configurația salvată. Continui?')) { event.preventDefault(); return; }
        submitting = true;
    }));
    window.addEventListener('beforeunload', event => { if (dirty && !submitting) { event.preventDefault(); event.returnValue = ''; } });
});
