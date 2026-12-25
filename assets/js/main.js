jQuery(document).ready(function ($) {
	$('.notice.is-dismissible').on('click', '.notice-dismiss', function (event) {
		event.preventDefault();
		var $this = $(this);
		if ('undefined' == $this.parent().attr('id')) {
			return;
		}
		$.post(ajaxurl, {
			action: 'tdp_dismiss_notice',
			nonce: 'undefined' !== typeof tdpNotices ? tdpNotices.nonce : '',
			id: $this.parent().attr('id')
		});

	});
});
