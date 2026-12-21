jQuery(function ($) {
    const rows = $('#aq-gallery-rows');
    if (!rows.length) return;
    const live = $('<p class="aq-gallery-live" role="status" aria-live="polite"></p>').insertAfter(rows);
    function announce(text) { live.text(text + ' Salvează pagina pentru a păstra modificările.'); rows.trigger('aq:gallerychange'); }
    rows.sortable({handle: '.dashicons-move', update: function () { announce('Ordinea fotografiilor a fost modificată.'); }});
    let sequence = 0;
    $('#aq-add-photo').on('click', function () {
        const frame = wp.media({title: 'Fotografii pentru această cameră', library: {type: 'image'}, multiple: true});
        frame.on('select', function () {
            frame.state().get('selection').each(function (model) {
                const index = 'new-' + Date.now() + '-' + (++sequence);
                const row = $($('#aq-photo-template').html().replaceAll('__INDEX__', index));
                row.find('input[name$="[id]"]').val(model.id);
                row.find('input[name$="[alt]"]').val(model.get('alt') || '');
                const image = model.get('sizes')?.thumbnail?.url || model.get('url');
                if (typeof image === 'string' && /^https?:\/\//i.test(image)) row.find('.aq-photo-preview').empty().append($('<img>', {src: image, alt: ''}));
                rows.append(row);
            });
            announce('Fotografiile au fost adăugate.');
        });
        frame.open();
    });
    rows.on('click', '.aq-remove-photo', function () {
        const row = $(this).closest('.aq-photo');
        const focus = row.next('.aq-photo').find('.aq-photo-up');
        row.remove();
        (focus.length ? focus : $('#aq-add-photo')).trigger('focus');
        announce('Fotografia a fost eliminată din galerie, nu din biblioteca Media.');
    });
    rows.on('click', '.aq-photo-up, .aq-photo-down', function () {
        const row = $(this).closest('.aq-photo');
        const other = $(this).hasClass('aq-photo-up') ? row.prev('.aq-photo') : row.next('.aq-photo');
        if (!other.length) return;
        if ($(this).hasClass('aq-photo-up')) row.insertBefore(other);
        else row.insertAfter(other);
        $(this).trigger('focus');
        announce('Ordinea fotografiilor a fost modificată.');
    });
});
