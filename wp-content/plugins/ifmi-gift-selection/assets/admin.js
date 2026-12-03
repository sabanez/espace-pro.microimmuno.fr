(function ($) {
    var $list = $('#ifmig-gifts');
    if (!$list.length) { return; }

    $('#ifmig-add').on('click', function () {
        var i = parseInt($list.data('next'), 10);
        $list.data('next', i + 1);
        $list.append($('#ifmig-tpl').html().replace(/__i__/g, i));
    });

    $list.on('click', '.ifmig-del', function () {
        if (window.confirm('¿Eliminar este regalo?')) { $(this).closest('.ifmig-gift-row').remove(); }
    });
    $list.on('click', '.ifmig-up', function () {
        var $r = $(this).closest('.ifmig-gift-row');
        $r.prev().before($r);
    });
    $list.on('click', '.ifmig-down', function () {
        var $r = $(this).closest('.ifmig-gift-row');
        $r.next().after($r);
    });

    $list.on('click', '.ifmig-pick', function () {
        var $box = $(this).closest('.ifmig-gr-img');
        var frame = wp.media({ title: 'Imagen del regalo', multiple: false, library: { type: 'image' } });
        frame.on('select', function () {
            var a = frame.state().get('selection').first().toJSON();
            var url = (a.sizes && a.sizes.thumbnail) ? a.sizes.thumbnail.url : a.url;
            $box.find('.ifmig-img-id').val(a.id);
            $box.find('img').attr('src', url).prop('hidden', false);
            $box.find('.ifmig-unpick').prop('hidden', false);
        });
        frame.open();
    });
    $list.on('click', '.ifmig-unpick', function () {
        var $box = $(this).closest('.ifmig-gr-img');
        $box.find('.ifmig-img-id').val(0);
        $box.find('img').prop('hidden', true).attr('src', '');
        $(this).prop('hidden', true);
    });
})(jQuery);
