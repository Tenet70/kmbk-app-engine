/**
 * KMBK App Engine Admin Media Pickers (Master Icon & Richer Install Screenshots).
 */
(function ($) {
	'use strict';

	function bindPicker(btnId, clearId, inputId, previewId, placeholderText, titleText) {
		var frame = null;

		$(btnId).on('click', function (e) {
			e.preventDefault();
			if (frame) {
				frame.open();
				return;
			}
			frame = wp.media({
				title: titleText,
				button: { text: 'Use Image' },
				library: { type: 'image' },
				multiple: false
			});
			frame.on('select', function () {
				var att = frame.state().get('selection').first().toJSON();
				$(inputId).val(att.id);
				var url = (att.sizes && att.sizes.thumbnail) ? att.sizes.thumbnail.url : att.url;
				$(previewId).html('<img src="' + url + '" alt="" />');
			});
			frame.open();
		});

		$(clearId).on('click', function (e) {
			e.preventDefault();
			$(inputId).val('0');
			$(previewId).html('<span>' + placeholderText + '</span>');
		});
	}

	$(function () {
		bindPicker('#kmbkae_pick_icon', '#kmbkae_clear_icon', '#kmbkae_icon_id', '#kmbkae_icon_preview', '512×512', 'Select 512x512 App Icon (PNG)');
		bindPicker('#kmbkae_pick_ss_mobile', '#kmbkae_clear_ss_mobile', '#kmbkae_ss_mobile_id', '#kmbkae_ss_mobile_preview', 'Mobile', 'Select Mobile Screenshot (Narrow)');
		bindPicker('#kmbkae_pick_ss_desktop', '#kmbkae_clear_ss_desktop', '#kmbkae_ss_desktop_id', '#kmbkae_ss_desktop_preview', 'Desktop', 'Select Desktop Screenshot (Wide)');
	});
})(jQuery);
