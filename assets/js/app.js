// Little Paws: small jQuery helpers used on every page.
$(function () {
  'use strict';

  // Flash messages from PHP
  $('#lp-toasts .toast').each(function () { new bootstrap.Toast(this).show(); });

  // Ask before a dangerous action: <form data-confirm="Delete this pet?"> or <button data-confirm="...">
  $(document).on('submit', 'form[data-confirm]', function (e) {
    var $form = $(this);
    if ($form.data('confirmed')) { return; }
    e.preventDefault();
    confirmBox($form.data('confirm'), $form.data('confirm-yes') || 'Yes', function () {
      $form.data('confirmed', true);
      $form[0].submit();   // native submit, skips this handler
    });
  });

  function confirmBox(message, yesLabel, onYes) {
    var $m = $('<div class="modal fade" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">' +
      '<div class="modal-body p-4"><p class="fs-5 mb-0"></p></div>' +
      '<div class="modal-footer border-0"><button type="button" class="btn btn-light btn-pill" data-bs-dismiss="modal">Go back</button>' +
      '<button type="button" class="btn btn-danger btn-pill px-4 lp-yes"></button></div></div></div></div>').appendTo('body');
    $m.find('p').text(message);
    $m.find('.lp-yes').text(yesLabel);
    var modal = new bootstrap.Modal($m[0]);
    var yes = false;
    $m.on('click', '.lp-yes', function () { yes = true; modal.hide(); });
    $m.on('hidden.bs.modal', function () { $m.remove(); if (yes) { onYes(); } });
    modal.show();
  }

  // Reload the page with the current choices, e.g. to show the free slots of the picked vet and date
  $(document).on('change', '.js-reload', function () {
    var $form = $(this).closest('form');
    var params = new URLSearchParams();
    $form.find('[data-keep]').each(function () {
      var $f = $(this);
      if ((this.type === 'radio' || this.type === 'checkbox') && !this.checked) { return; }
      if ($f.val()) { params.set(this.name, $f.val()); }
    });
    window.location.search = params.toString();
  });

  // Photo preview before upload
  $(document).on('change', 'input[type=file][data-preview]', function () {
    var file = this.files[0], $target = $($(this).data('preview'));
    if (!file) { return; }
    var reader = new FileReader();
    reader.onload = function (e) { $target.html('<img src="' + e.target.result + '" alt="Photo preview">'); };
    reader.readAsDataURL(file);
  });

  // Visit form: add or remove a medicine row
  $(document).on('click', '#add-med', function () {
    var $row = $($('#med-template').html());
    $('#med-rows').append($row);
  });
  $(document).on('click', '.lp-remove-med', function () { $(this).closest('.lp-med').remove(); });

  // Pet form: show the "type the breed" hint based on species
  $(document).on('change', 'input[name=species]', function () {
    var list = $(this).val() === 'dog' ? '#dog-breeds' : ($(this).val() === 'cat' ? '#cat-breeds' : '');
    $('#breed').attr('list', list.replace('#', ''));
  });
});
