/*
 * Hitung kata dari HTML editor. Aturan harus sama dengan App\Support\WordCount::fromHtml():
 * tag jadi spasi, entity di-decode, kata = token non-spasi yang memuat huruf/angka.
 */
(function ($) {
    'use strict';

    window.countWords = function (html) {
        // <textarea> hanya decode entity, tidak merender/menjalankan HTML
        var text = $('<textarea>').html(String(html || '').replace(/<[^>]*>/g, ' ')).val();
        return text.split(/[\s ]+/).filter(function (t) { return /[\p{L}\p{N}]/u.test(t); }).length;
    };

    window.updateWordCount = function (html, target) {
        $(target || '#wordCount').text('Jumlah kata: ' + window.countWords(html));
    };
})(jQuery);
