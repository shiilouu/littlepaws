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

  // Cancel dialog: <button data-cancel-id="12" data-cancel-note="Maya, Tue Dec 8, 10:00 AM">
  $(document).on('click', '[data-cancel-id]', function () {
    $('#cancel-id').val($(this).data('cancel-id'));
    if ($(this).data('cancel-note')) { $('#cancel-note').text($(this).data('cancel-note')); }
    $('#cancel_reason').prop('selectedIndex', 0);
    $('#cancel_other').val('').removeClass('is-invalid');
    bootstrap.Modal.getOrCreateInstance(document.getElementById('cancel-modal')).show();
  });
  $(document).on('submit', '#cancel-modal form', function (e) {
    if ($('#cancel_reason').val() === 'Other' && !$.trim($('#cancel_other').val())) {
      e.preventDefault();
      $('#cancel_other').addClass('is-invalid').trigger('focus');
    }
  });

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

  // Pet form: breed list and sample photo from TheDogAPI / TheCatAPI, through our REST API (FR-04)
  var breeds = {};
  function breedApi() { return $('#breed').data('api'); }

  function loadBreeds(species) {
    var $list = $('#breed-list');
    breeds = {};
    if (species !== 'dog' && species !== 'cat') {
      $list.empty();
      $('#breed-source').text('Type the breed, if you know it.');
      showSample();
      return;
    }
    $('#breed-source').text('Loading ' + species + ' breeds...');
    $.getJSON(breedApi(), { species: species }).done(function (res) {
      $list.empty();
      $.each(res.data, function (i, b) {
        breeds[b.name.toLowerCase()] = b;
        $list.append($('<option>').val(b.name));
      });
      $('#breed-source').text(res.meta.source === 'api'
        ? 'Breeds loaded from ' + (species === 'dog' ? 'TheDogAPI' : 'TheCatAPI') + '.'
        : 'Breeds from the saved list. Type the breed if it is not there.');
      showSample();
    }).fail(function () {
      $('#breed-source').text('Could not load the breed list. You can still type the breed.');
    });
  }

  function showSample() {
    var b = breeds[$.trim($('#breed').val()).toLowerCase()];
    var $box = $('#breed-sample');
    if (!b) { $box.addClass('d-none'); $('#sample_photo').val(''); $('#use_sample').prop('checked', false); return; }
    $('#breed-sample-name').text(b.name);
    $('#breed-sample-info').text([b.temperament, b.life_span ? 'Life span: ' + b.life_span : ''].filter(Boolean).join(' · '));
    var render = function (url) {
      $('#sample_photo').val(url || '');
      $('#breed-sample-img').attr({ src: url || '', alt: url ? 'Sample photo of a ' + b.name : '' }).toggle(!!url);
      $('#use_sample').closest('.form-check').toggle(!!url);
      $box.toggleClass('d-none', !url && !b.temperament);
    };
    if (b.image_url || !b.breed_id) { render(b.image_url); return; }
    // The photo is fetched from the API once, then saved in breed_cache
    $.getJSON(breedApi(), { species: $('input[name=species]:checked').val(), breed_id: b.breed_id }).done(function (res) {
      b.image_url = res.data.image_url;
      if (breeds[$.trim($('#breed').val()).toLowerCase()] === b) { render(b.image_url); }
    }).fail(function () { render(null); });
  }

  if ($('#breed').length) {
    loadBreeds($('input[name=species]:checked').val());
    $(document).on('change', 'input[name=species]', function () { $('#breed').val(''); loadBreeds($(this).val()); });
    $(document).on('change input', '#breed', showSample);
  }
});
