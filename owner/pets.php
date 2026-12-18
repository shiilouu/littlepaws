<?php
// My pets: add, edit and delete (FR-03).
// Breed list and sample photo for dogs and cats come from TheDogAPI / TheCatAPI through
// our own REST API (GET api/v1/breeds), with breed_cache as the backup (FR-04).
$root = '../';
require __DIR__ . '/../includes/init.php';
$me = require_role('owner');

$findPet = fn (int $id) => row('SELECT * FROM pets WHERE pet_id = ? AND owner_id = ?', [$id, $me['user_id']]);
$error = '';
$form = ['pet_id' => 0, 'name' => '', 'species' => 'cat', 'breed' => '', 'age' => '', 'weight_kg' => '', 'photo' => null];

if (isset($_GET['edit'])) {
    $form = $findPet((int) $_GET['edit']) ?? $form;
}

if (is_post()) {
    check_csrf();

    if (post('action') === 'delete') {
        $pet = $findPet((int) post('pet_id'));
        if ($pet) {
            q('DELETE FROM pets WHERE pet_id = ?', [$pet['pet_id']]);
            if ($pet['photo'] && str_starts_with($pet['photo'], 'uploads/pets/pet_')) {
                @unlink(__DIR__ . '/../' . $pet['photo']);
            }
            flash($pet['name'] . ' was deleted.');
        }
        redirect('pets.php');
    }

    // Add or edit
    $id = (int) post('pet_id');
    $old = $id ? $findPet($id) : null;
    $form = [
        'pet_id' => $id,
        'name' => post('name'),
        'species' => in_array(post('species'), ['dog', 'cat', 'other'], true) ? post('species') : '',
        'breed' => post('breed'),
        'age' => post('age'),
        'weight_kg' => post('weight_kg'),
        'photo' => $old['photo'] ?? null,
    ];
    if ($id && !$old) {
        $error = 'Pet not found.';
    } elseif ($form['name'] === '' || $form['species'] === '') {
        $error = 'Please enter the pet\'s name and species.';
    } elseif ($form['age'] !== '' && (!ctype_digit($form['age']) || (int) $form['age'] > 40)) {
        $error = 'Please enter a valid age in years.';
    } elseif ($form['weight_kg'] !== '' && (!is_numeric($form['weight_kg']) || $form['weight_kg'] < 0 || $form['weight_kg'] > 150)) {
        $error = 'Please enter a valid weight in kg.';
    } else {
        try {
            $photo = save_photo('photo');
            // No upload: the owner may use the breed's sample photo from TheDogAPI / TheCatAPI (saved as a URL)
            if ($photo === null && !empty($_POST['use_sample']) && is_breed_photo_url(post('sample_photo'))) {
                $photo = mb_substr(post('sample_photo'), 0, 255);
            }
        } catch (RuntimeException $ex) {
            $error = $ex->getMessage();
        }
    }

    if (!$error) {
        $values = [mb_substr($form['name'], 0, 50), $form['species'], $form['breed'] !== '' ? mb_substr($form['breed'], 0, 100) : null,
                   $form['age'] !== '' ? (int) $form['age'] : null, $form['weight_kg'] !== '' ? round((float) $form['weight_kg'], 2) : null,
                   $photo ?? $form['photo']];
        if ($id) {
            q('UPDATE pets SET name = ?, species = ?, breed = ?, age = ?, weight_kg = ?, photo = ? WHERE pet_id = ?', [...$values, $id]);
            if ($photo && $old['photo'] && str_starts_with($old['photo'], 'uploads/pets/pet_')) {
                @unlink(__DIR__ . '/../' . $old['photo']);
            }
            flash($form['name'] . ' was updated.');
        } else {
            q('INSERT INTO pets (name, species, breed, age, weight_kg, photo, owner_id) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$values, $me['user_id']]);
            flash($form['name'] . ' was added.');
        }
        redirect('pets.php');
    }
}

$pets = rows('SELECT * FROM pets WHERE owner_id = ? ORDER BY pet_id', [$me['user_id']]);
$tones = ['blue', 'lavender', 'butter', 'mint'];

$title = 'My pets · Little Paws';
$layout = 'owner';
$active = 'pets';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><h1 class="lp-page-title">My pets</h1><p class="text-secondary m-0">Add, edit or remove the pets you bring to Little Paws.</p></div>
<div class="row g-4 align-items-start">
  <div class="col-xl-8"><div class="row g-3">
    <?php foreach ($pets as $p): ?>
      <div class="col-md-6"><div class="lp-card p-3 d-flex flex-column gap-3 h-100">
        <div class="lp-photo lp-tone-<?= $tones[$p['pet_id'] % 4] ?>">
          <?php if ($p['photo']): ?><img src="<?= e(photo_src($p['photo'])) ?>" alt="<?= e($p['name']) ?>">
          <?php else: ?><i class="bi bi-image" aria-hidden="true"></i>No photo yet<?php endif; ?>
        </div>
        <div class="px-2 d-flex flex-column gap-2 flex-grow-1">
          <div class="d-flex justify-content-between align-items-center"><h2 class="h4 m-0"><?= e($p['name']) ?></h2>
            <span class="lp-chip <?= $p['species'] === 'dog' ? 'lp-tone-blue' : 'lp-tone-lavender' ?>"><?= e(ucfirst($p['species'])) ?></span></div>
          <div class="row g-2">
            <div class="col-4"><div class="lp-stat">Breed<strong class="text-truncate"><?= e($p['breed'] ?: '—') ?></strong></div></div>
            <div class="col-4"><div class="lp-stat">Age<strong><?= $p['age'] !== null ? $p['age'] . ($p['age'] == 1 ? ' yr' : ' yrs') : '—' ?></strong></div></div>
            <div class="col-4"><div class="lp-stat">Weight<strong><?= $p['weight_kg'] !== null ? (float) $p['weight_kg'] . ' kg' : '—' ?></strong></div></div>
          </div>
          <div class="d-flex gap-2 mt-auto pb-1">
            <a href="?edit=<?= $p['pet_id'] ?>#pet-form" class="btn btn-soft btn-pill flex-fill">Edit</a>
            <form method="post" class="flex-fill" data-confirm="Delete <?= e($p['name']) ?>? This also removes <?= e($p['name']) ?>'s appointments and records." data-confirm-yes="Delete pet">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="pet_id" value="<?= $p['pet_id'] ?>">
              <button type="submit" class="btn btn-soft-danger btn-pill w-100">Delete</button>
            </form>
          </div>
          <a href="book.php?pet=<?= $p['pet_id'] ?>" class="small fw-semibold text-center">Book for <?= e($p['name']) ?></a>
        </div>
      </div></div>
    <?php endforeach; ?>
    <?php if (!$pets): ?><div class="col-12"><div class="lp-card lp-empty"><i class="bi bi-heart"></i>No pets yet. Use the form to add your first pet.</div></div><?php endif; ?>
  </div></div>

  <div class="col-xl-4">
    <form method="post" enctype="multipart/form-data" class="lp-card lp-card-lg position-sticky" style="top:24px" id="pet-form">
      <?= csrf_field() ?><input type="hidden" name="pet_id" value="<?= (int) $form['pet_id'] ?>">
      <h2 class="h4 mb-3"><?= $form['pet_id'] ? 'Edit ' . e($form['name']) : 'Add a pet' ?></h2>
      <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
      <div class="mb-3"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" value="<?= e($form['name']) ?>" maxlength="50" placeholder="Your pet's name" required></div>
      <fieldset class="mb-3"><legend class="form-label">Species</legend><div class="d-flex gap-2">
        <?php foreach (['dog' => 'Dog', 'cat' => 'Cat', 'other' => 'Other'] as $val => $label): ?>
          <input type="radio" class="btn-check" name="species" id="sp-<?= $val ?>" value="<?= $val ?>" <?= $form['species'] === $val ? 'checked' : '' ?>>
          <label class="lp-choice lp-choice-box" for="sp-<?= $val ?>"><?= $label ?></label>
        <?php endforeach; ?>
      </div></fieldset>
      <div class="mb-3"><label class="form-label" for="breed">Breed</label>
        <input class="form-control" id="breed" name="breed" value="<?= e($form['breed']) ?>" maxlength="100" list="breed-list" autocomplete="off" data-api="<?= e(base_url('api/v1/breeds')) ?>" placeholder="Pick from the list or type it">
        <datalist id="breed-list"><?php foreach (in_array($form['species'], ['dog', 'cat'], true) ? rows('SELECT name FROM breed_cache WHERE species = ? ORDER BY name', [$form['species']]) : [] as $b): ?><option value="<?= e($b['name']) ?>"><?php endforeach; ?></datalist>
        <small class="text-secondary d-block mt-1" id="breed-source">Breeds for dogs and cats come from TheDogAPI and TheCatAPI.</small>
        <div class="lp-breed-sample mt-2 d-none" id="breed-sample">
          <img src="" alt="" id="breed-sample-img">
          <div class="small">
            <strong class="d-block" id="breed-sample-name"></strong>
            <span class="text-secondary d-block" id="breed-sample-info"></span>
            <div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="use_sample" name="use_sample" value="1">
              <label class="form-check-label" for="use_sample">Use this sample photo if I don't upload one</label></div>
          </div>
          <input type="hidden" name="sample_photo" id="sample_photo" value="">
        </div>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-6"><label class="form-label" for="age">Age (years)</label><input type="number" min="0" max="40" class="form-control" id="age" name="age" value="<?= e($form['age']) ?>" placeholder="0"></div>
        <div class="col-6"><label class="form-label" for="weight_kg">Weight (kg)</label><input type="number" min="0" max="150" step="0.1" class="form-control" id="weight_kg" name="weight_kg" value="<?= e($form['weight_kg'] !== '' && $form['weight_kg'] !== null ? (float) $form['weight_kg'] : '') ?>" placeholder="0.0"></div>
      </div>
      <label class="form-label" for="photo">Photo (optional, up to 3 MB)</label>
      <div class="d-flex gap-3 align-items-center mb-4">
        <span class="lp-avatar lp-avatar-lg lp-tone-lavender" id="photo-preview"><?php if ($form['photo']): ?><img src="<?= e(photo_src($form['photo'])) ?>" alt=""><?php else: ?><i class="bi bi-camera"></i><?php endif; ?></span>
        <input type="file" class="form-control" id="photo" name="photo" accept="image/jpeg,image/png,image/webp,image/gif" data-preview="#photo-preview">
      </div>
      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-pill flex-fill py-2">Save pet</button>
        <?php if ($form['pet_id']): ?><a href="pets.php" class="btn btn-light btn-pill">Cancel</a><?php endif; ?>
      </div>
    </form>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
