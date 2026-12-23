document.addEventListener('DOMContentLoaded', function () {
    const normalize = value => String(value).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    document.querySelectorAll('.aq-room-catalog-search').forEach(search => search.addEventListener('input', () => {
        const area = search.closest('[role=tabpanel]');
        area.querySelectorAll('[data-catalog-search]').forEach(row => { row.hidden = !row.dataset.catalogSearch.includes(normalize(search.value)); });
    }));
    const form = document.getElementById('aq-hotel-info-form');
    if (!form) return;
    const root = form.closest('.aq-info');
    const tabs = [...root.querySelectorAll('[data-info-tab]')];
    const live = root.querySelector('#aq-info-live');
    const favoritesField = form.elements.icon_favorites;
    let favorites = new Set(JSON.parse(favoritesField.value));
    let dirty = false; let submitting = false;
    function tab(key, focus = false) {
        tabs.forEach(button => {
            const active = button.dataset.infoTab === key;
            button.setAttribute('aria-selected', String(active)); button.tabIndex = active ? 0 : -1;
            root.querySelector('#' + button.getAttribute('aria-controls')).hidden = !active;
            if (active && focus) button.focus();
        });
        form.elements.active_tab.value = key;
    }
    tabs.forEach((button, index) => {
        button.addEventListener('click', () => tab(button.dataset.infoTab));
        button.addEventListener('keydown', event => {
            let next;
            if (['ArrowDown', 'ArrowRight'].includes(event.key)) next = (index + 1) % tabs.length;
            if (['ArrowUp', 'ArrowLeft'].includes(event.key)) next = (index + tabs.length - 1) % tabs.length;
            if (event.key === 'Home') next = 0;
            if (event.key === 'End') next = tabs.length - 1;
            if (next !== undefined) { event.preventDefault(); tab(tabs[next].dataset.infoTab, true); }
        });
    });
    root.querySelectorAll('.aq-item-search').forEach(search => search.addEventListener('input', () => {
        search.closest('[role=tabpanel]').querySelectorAll('[data-catalog-search]').forEach(row => { row.hidden = !row.dataset.catalogSearch.includes(normalize(search.value)); });
    }));
    function refreshIcons(scope) {
        const filter = scope.querySelector('.aq-icon-filters');
        if (!filter) return;
        const text = normalize(filter.querySelector('.aq-icon-search').value);
        const group = filter.querySelector('.aq-icon-group').value;
        const onlyFavorites = filter.querySelector('.aq-icon-favorites-only').checked;
        scope.querySelectorAll('.aq-icon-tile').forEach(tile => {
            const favorite = favorites.has(tile.dataset.iconId);
            tile.hidden = !normalize(tile.dataset.iconSearch).includes(text) || (group && tile.dataset.iconGroup !== group) || (onlyFavorites && !favorite);
            const button = tile.querySelector('.aq-favorite-icon');
            button.setAttribute('aria-pressed', String(favorite)); button.textContent = favorite ? '★' : '☆';
        });
    }
    const iconScopes = [root.querySelector('#aq-info-panel-icons'), root.querySelector('#aq-icon-dialog')];
    iconScopes.forEach(refreshIcons);
    iconScopes.forEach(scope => scope.querySelectorAll('input, select').forEach(input => input.addEventListener('input', () => refreshIcons(scope))));
    const dialog = root.querySelector('#aq-icon-dialog');
    root.querySelectorAll('.aq-pick-icon').forEach(button => button.addEventListener('click', () => dialog.showModal()));
    root.querySelector('.aq-close-icon-dialog').addEventListener('click', () => dialog.close());
    root.addEventListener('click', event => {
        const favorite = event.target.closest('.aq-favorite-icon');
        const choose = event.target.closest('.aq-choose-icon');
        if (favorite) {
            const id = favorite.closest('.aq-icon-tile').dataset.iconId;
            if (favorites.has(id)) favorites.delete(id); else favorites.add(id);
            favoritesField.value = JSON.stringify([...favorites]); dirty = true;
            iconScopes.forEach(refreshIcons); live.textContent = 'Favoritele vor fi păstrate la salvare.';
        }
        if (choose) {
            const input = form.querySelector('[name="catalog_item[icon]"]');
            if (!input) { live.textContent = 'Deschide sau adaugă un element din catalog înainte de a-i alege iconița.'; return; }
            input.value = choose.closest('.aq-icon-tile').dataset.iconId;
            const preview = root.querySelector('#aq-selected-icon'); preview.replaceChildren(choose.querySelector('svg').cloneNode(true));
            const name = document.createElement('span'); name.textContent = choose.dataset.iconLabel; preview.append(name);
            if (dialog.open) dialog.close();
            tab(form.dataset.itemTab); dirty = true; live.textContent = 'Iconița a fost selectată. Salvează modificările.';
        }
        if (event.target.closest('.aq-remove-icon')) {
            form.querySelector('[name="catalog_item[icon]"]').value = '';
            root.querySelector('#aq-selected-icon').textContent = 'Fără iconiță'; dirty = true;
        }
    });
    form.addEventListener('input', () => { dirty = true; });
    form.addEventListener('change', () => { dirty = true; });
    form.addEventListener('submit', () => { submitting = true; });
    form.addEventListener('invalid', event => {
        const panel = event.target.closest('[role=tabpanel]');
        if (panel) tab(panel.id.replace('aq-info-panel-', ''));
    }, true);
    window.addEventListener('beforeunload', event => { if (dirty && !submitting) { event.preventDefault(); event.returnValue = ''; } });
});
