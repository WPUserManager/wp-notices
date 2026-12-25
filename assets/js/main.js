jQuery(document).ready(function ($) {
	$('.notice.is-dismissible').on('click', '.notice-dismiss', function (event) {
		event.preventDefault();
		var $notice = $(this).parent();
		var action = $notice.attr('data-tdp-action');
		if (!action || !$notice.attr('id')) {
			return;
		}
		$.post(ajaxurl, {
			action: action,
			nonce: $notice.attr('data-tdp-nonce'),
			id: $notice.attr('id')
		});

	});
});
