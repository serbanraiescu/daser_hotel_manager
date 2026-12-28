document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('aq-pricing-form');
    if (!form) return;
    const root = form.closest('.aq-pricing');
    const tabs = [...root.querySelectorAll('[data-pricing-tab]')];
    const live = root.querySelector('#aq-pricing-live');
    let dirty = false, submitting = false;
    function showTab(key, focus = false) {
        tabs.forEach(button => {
            const active = button.dataset.pricingTab === key;
            button.setAttribute('aria-selected', String(active)); button.tabIndex = active ? 0 : -1;
            root.querySelector('#' + button.getAttribute('aria-controls')).hidden = !active;
            if (active && focus) button.focus();
        });
        form.elements.active_tab.value = key;
    }
    tabs.forEach((button, index) => {
        button.addEventListener('click', () => showTab(button.dataset.pricingTab));
        button.addEventListener('keydown', event => {
            let next;
            if (['ArrowDown', 'ArrowRight'].includes(event.key)) next = (index + 1) % tabs.length;
            if (['ArrowUp', 'ArrowLeft'].includes(event.key)) next = (index + tabs.length - 1) % tabs.length;
            if (event.key === 'Home') next = 0;
            if (event.key === 'End') next = tabs.length - 1;
            if (next !== undefined) { event.preventDefault(); showTab(tabs[next].dataset.pricingTab, true); }
        });
    });
    function conditions() {
        root.querySelectorAll('[data-pricing-condition]').forEach(group => {
            const active = form.elements['pricing[' + group.dataset.pricingCondition + ']'].value === group.dataset.value;
            group.hidden = !active;
            group.querySelectorAll('input').forEach(input => { input.required = active; });
        });
        const cotAmount = form.elements['pricing[cot_amount]'];
        const cotUnit = form.elements['pricing[cot_unit]'];
        if (cotAmount && cotUnit) cotUnit.required = cotAmount.value.trim() !== '';
    }
    conditions();
    form.addEventListener('change', () => { conditions(); dirty = true; });
    form.addEventListener('input', event => {
        if (event.target.name === 'pricing[cot_amount]') conditions();
        dirty = true;
    });
    const rules = form.querySelector('#aq-child-rules');
    const add = form.querySelector('#aq-add-child');
    function updateRules() {
        add.disabled = rules.children.length >= 20;
        rules.querySelectorAll('input, select').forEach(input => { input.required = true; });
    }
    add.addEventListener('click', () => {
        if (rules.children.length >= 20) return;
        const index = rules.dataset.nextIndex;
        const template = form.querySelector('#aq-child-template');
        const holder = document.createElement('template');
        holder.innerHTML = template.innerHTML.replaceAll('__INDEX__', index);
        rules.append(holder.content.cloneNode(true)); rules.dataset.nextIndex = String(Number(index) + 1);
        updateRules(); rules.lastElementChild.querySelector('input').focus(); dirty = true;
        live.textContent = 'Interval adăugat. Completează valorile și salvează.';
    });
    rules.addEventListener('click', event => {
        const remove = event.target.closest('.aq-remove-child');
        if (!remove) return;
        remove.closest('.aq-child-rule').remove(); updateRules(); dirty = true; add.focus();
        live.textContent = 'Interval eliminat din formular. Modificarea se aplică la salvare.';
    });
    updateRules();
    form.addEventListener('invalid', event => {
        const panel = event.target.closest('[role=tabpanel]');
        if (panel) showTab(panel.id.replace('aq-pricing-panel-', ''));
    }, true);
    form.addEventListener('submit', () => { submitting = true; });
    window.addEventListener('beforeunload', event => { if (dirty && !submitting) { event.preventDefault(); event.returnValue = ''; } });
});
