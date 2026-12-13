/* global jQuery */
(function ($) {
    'use strict';

    $(document).on('keydown', '#orphanix-wizard .orphanix-scan-option', function (event) {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            this.click();
        }
    });

    $(function () {
        $('select[name="orphanix_bulk_action"]').on('change', function () {
            var confirmBox = $(this).closest('form').find('.orphanix-confirm-delete');
            confirmBox.toggle(this.value === 'delete');
            confirmBox.find('input').prop('checked', false);
        }).trigger('change');
    });
})(jQuery);
