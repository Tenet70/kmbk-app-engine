/**
 * KMBK App Engine Admin Media Picker for Master PWA Icon.
 */
(function ($) {
	'use strict';

	$(function () {
		var frame = null;

		$('#kmbkae_pick_icon').on('click', function (e) {
			e.preventDefault();
			if (frame) {
				frame.open();
				return;
			}
			frame = wp.media({
				title: 'Select 512x512 App Icon (PNG)',
				button: { text: 'Use as App Icon' },
				library: { type: 'image' },
				multiple: false
			});
			frame.on('select', function () {
				var att = frame.state().get('selection').first().toJSON();
				$('#kmbkae_icon_id').val(att.id);
				var url = (att.sizes && att.sizes.thumbnail) ? att.sizes.thumbnail.url : att.url;
				$('#kmbkae_icon_preview').html('<img src="' + url + '" alt="" />');
			});
			frame.open();
		});

		$('#kmbkae_clear_icon').on('click', function (e) {
			e.preventDefault();
			$('#kmbkae_icon_id').val('0');
			$('#kmbkae_icon_preview').html('<span>512×512</span>');
		});
	});
})(jQuery);
