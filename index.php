<?php
// Public home page
$root = '';
require __DIR__ . '/includes/init.php';
$user = current_user();
$bookUrl = $user && $user['role'] === 'owner' ? 'owner/book.php' : ($user ? home_url($user) : 'login.php');
$title = 'Little Paws Veterinary Clinic';
require __DIR__ . '/includes/header.php';
?>
<header class="container-xl lp-public-nav">
  <nav class="navbar navbar-expand-md p-0">
    <a class="navbar-brand" href="index.php" aria-label="Little Paws home"><img src="assets/img/logo.png" alt="Little Paws" class="lp-logo" style="height:40px"></a>
    <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#pubNav" aria-controls="pubNav" aria-expanded="false" aria-label="Open menu"><i class="bi bi-list fs-2"></i></button>
    <div class="collapse navbar-collapse" id="pubNav">
      <ul class="navbar-nav mx-auto gap-md-3">
        <li class="nav-item"><a class="nav-link active" aria-current="page" href="index.php">Home</a></li>
        <li class="nav-item"><a class="nav-link" href="#services">Services</a></li>
        <li class="nav-item"><a class="nav-link" href="#how">How it works</a></li>
        <li class="nav-item"><a class="nav-link" href="#records">Pet records</a></li>
      </ul>
      <div class="d-flex gap-2 align-items-center">
        <?php if ($user): ?>
          <a href="<?= home_url($user) ?>" class="btn btn-primary btn-pill py-2">Go to my dashboard</a>
        <?php else: ?>
          <a href="login.php" class="btn btn-link fw-semibold text-decoration-none">Log in</a>
          <a href="login.php" class="btn btn-primary btn-pill py-2">Book an appointment</a>
        <?php endif; ?>
      </div>
    </div>
  </nav>
</header>

<main>
<section class="container-xl lp-hero">
  <span class="lp-float lp-tone-blue" style="left:12%;top:40px" aria-hidden="true"><i class="bi bi-heart-fill"></i></span>
  <span class="lp-float lp-tone-butter" style="left:9%;top:210px" aria-hidden="true"><i class="bi bi-star-fill"></i></span>
  <span class="lp-float lp-tone-lavender" style="right:12%;top:80px" aria-hidden="true"><i class="bi bi-heart-fill"></i></span>
  <span class="lp-float lp-tone-mint" style="right:10%;top:230px" aria-hidden="true"><i class="bi bi-plus-lg"></i></span>
  <span class="lp-eyebrow">Little Paws Veterinary Clinic</span>
  <h1>Care for your little pets, booked in <span class="lp-underline">minutes.<svg aria-hidden="true" viewBox="0 0 220 18" preserveAspectRatio="none"><path d="M4 12 C 50 4, 120 3, 216 9 M 30 15 C 90 10, 150 10, 200 13" fill="none" stroke="#145fc4" stroke-opacity="0.45" stroke-width="4" stroke-linecap="round"/></svg></span></h1>
  <p class="lead">Pick a vet, a date and a free time slot online, then track every visit and vaccine of your pets in one place.</p>
  <div class="d-flex flex-wrap gap-4 justify-content-center align-items-center mt-4">
    <a href="<?= $bookUrl ?>" class="lp-cta-group lp-book-link"><span class="btn btn-navy btn-pill py-3 px-4">Book an appointment</span><span class="lp-cta-icon" aria-hidden="true"><i class="bi bi-calendar-heart"></i></span></a>
    <a href="#services" class="fw-medium text-body">See all services <i class="bi bi-chevron-right small"></i></a>
  </div>
  <div class="lp-hero-cards">
    <div class="lp-hero-card lp-side lp-tone-lavender"><i class="bi bi-image" aria-hidden="true"></i>Maya photo (cat)<span class="lp-name-tag">Maya</span></div>
    <div class="lp-hero-card" style="background:#cfe2ff">
      <img src="assets/img/hero-corgi.png" alt="Corgi licking its nose">
            <span class="lp-confirm-tag"><span class="lp-avatar lp-avatar-sm lp-tone-mint"><i class="bi bi-check-lg"></i></span><span class="d-flex flex-column small text-secondary lh-sm">Booking confirmed<strong class="text-body">Tue, 10:00 AM</strong></span></span>
    </div>
    <div class="lp-hero-card lp-side lp-tone-butter"><i class="bi bi-image" aria-hidden="true"></i>Tofu photo (cat)<span class="lp-name-tag">Tofu</span></div>
  </div>
</section>

<section id="services" class="lp-marquee-wrap" aria-label="Services">
  <div class="lp-marquee">
    <?php $services = [['Checkups', '#145fc4'], ['Vaccinations', '#7b61ff'], ['Consultations', '#e8a400'], ['Surgery', '#1d9a5b'],
                       ['Deworming', '#e2574c'], ['Visit and vaccine records', '#3fa7d6'], ['Appointment tracking', '#d6b400'], ['In-clinic pharmacy', '#c06bd6']];
    foreach ([false, true] as $copy): ?>
      <span class="d-flex gap-3"<?= $copy ? ' aria-hidden="true"' : '' ?>>
        <?php foreach ($services as [$name, $color]): ?><span class="lp-pill"><i class="bi bi-circle-fill" style="color:<?= $color ?>"></i><?= $name ?></span><?php endforeach; ?>
      </span>
    <?php endforeach; ?>
  </div>
</section>

<section class="container-xl py-5">
  <div class="text-center mb-4"><span class="lp-eyebrow">Appointment types</span><h2 class="display-6 fw-semibold mt-2">Book the visit your pet needs</h2></div>
  <div class="row g-3">
    <div class="col-sm-6 col-lg-3"><div class="lp-card h-100 d-flex flex-column gap-3"><span class="lp-feature-icon lp-tone-blue"><i class="bi bi-clipboard2-pulse"></i></span><h3 class="h5 m-0">Checkup</h3><p class="text-secondary m-0">A routine visit to see how your pet is doing.</p><a href="<?= $bookUrl ?><?= $user && $user['role'] === 'owner' ? '?type=checkup' : '' ?>" class="btn btn-navy btn-pill mt-auto lp-book-link" data-type="checkup">Book a checkup</a></div></div>
    <div class="col-sm-6 col-lg-3"><div class="lp-card h-100 d-flex flex-column gap-3"><span class="lp-feature-icon lp-tone-lavender"><i class="bi bi-eyedropper"></i></span><h3 class="h5 m-0">Vaccination</h3><p class="text-secondary m-0">Shots on time, with the next due date saved to your pet's tracker.</p><a href="<?= $bookUrl ?><?= $user && $user['role'] === 'owner' ? '?type=vaccination' : '' ?>" class="btn btn-navy btn-pill mt-auto lp-book-link" data-type="vaccination">Book a vaccination</a></div></div>
    <div class="col-sm-6 col-lg-3"><div class="lp-card h-100 d-flex flex-column gap-3"><span class="lp-feature-icon lp-tone-butter"><i class="bi bi-chat-heart"></i></span><h3 class="h5 m-0">Consultation</h3><p class="text-secondary m-0">Tell us your concern and talk it through with a vet.</p><a href="<?= $bookUrl ?><?= $user && $user['role'] === 'owner' ? '?type=consultation' : '' ?>" class="btn btn-navy btn-pill mt-auto lp-book-link" data-type="consultation">Book a consultation</a></div></div>
    <div class="col-sm-6 col-lg-3"><div class="lp-card h-100 d-flex flex-column gap-3"><span class="lp-feature-icon lp-tone-mint"><i class="bi bi-bandaid"></i></span><h3 class="h5 m-0">Surgery</h3><p class="text-secondary m-0">Planned procedures, scheduled ahead with your vet.</p><a href="<?= $bookUrl ?><?= $user && $user['role'] === 'owner' ? '?type=surgery' : '' ?>" class="btn btn-navy btn-pill mt-auto lp-book-link" data-type="surgery">Book a surgery</a></div></div>
  </div>
</section>

<section id="how" class="container-xl pb-5">
  <div class="lp-card lp-card-blue p-4 p-lg-5" style="border-radius:36px">
    <span class="small opacity-75">How it works</span>
    <h2 class="display-6 fw-semibold mt-1 mb-4">From booking to visit in four steps</h2>
    <div class="row g-3">
      <div class="col-sm-6 col-lg-3"><div class="h-100 p-4 rounded-4" style="background:rgba(255,255,255,.1)"><div class="lp-step-num">01</div><h3 class="h6 fw-semibold mt-2">Create your account</h3><p class="small m-0 opacity-75">Sign up with your name and email.</p></div></div>
      <div class="col-sm-6 col-lg-3"><div class="h-100 p-4 rounded-4" style="background:rgba(255,255,255,.1)"><div class="lp-step-num">02</div><h3 class="h6 fw-semibold mt-2">Add your pets</h3><p class="small m-0 opacity-75">Save each pet with its breed, age and weight.</p></div></div>
      <div class="col-sm-6 col-lg-3"><div class="h-100 p-4 rounded-4" style="background:rgba(255,255,255,.1)"><div class="lp-step-num">03</div><h3 class="h6 fw-semibold mt-2">Pick a vet and slot</h3><p class="small m-0 opacity-75">Only free time slots are shown, one booking per slot.</p></div></div>
      <div class="col-sm-6 col-lg-3"><div class="h-100 p-4 rounded-4" style="background:rgba(255,255,255,.1)"><div class="lp-step-num">04</div><h3 class="h6 fw-semibold mt-2">Get confirmed</h3><p class="small m-0 opacity-75">The clinic confirms your booking and you see the status anytime.</p></div></div>
    </div>
  </div>
</section>

<section id="records" class="container-xl pb-5">
  <div class="row g-5 align-items-center">
    <div class="col-lg-5"><div class="lp-arch lp-tone-blue"><i class="bi bi-image fs-1" aria-hidden="true"></i><span class="small fw-medium">Dog photo</span></div></div>
    <div class="col-lg-7">
      <h2 class="display-6 fw-semibold">Your pet's records, in one place</h2>
      <p class="text-secondary fs-5">See every visit and vaccine your pet has had at Little Paws, and when the next one is due.</p>
      <div class="row g-3 mt-2">
        <div class="col-sm-6"><div class="lp-card p-3 d-flex gap-3 align-items-center"><span class="lp-feature-icon lp-tone-blue"><i class="bi bi-file-medical"></i></span>Visit records: diagnosis and treatment</div></div>
        <div class="col-sm-6"><div class="lp-card p-3 d-flex gap-3 align-items-center"><span class="lp-feature-icon lp-tone-lavender"><i class="bi bi-eyedropper"></i></span>Vaccine tracker with next due dates</div></div>
        <div class="col-sm-6"><div class="lp-card p-3 d-flex gap-3 align-items-center"><span class="lp-feature-icon lp-tone-butter"><i class="bi bi-bell"></i></span>Appointment status at a glance</div></div>
        <div class="col-sm-6"><div class="lp-card p-3 d-flex gap-3 align-items-center"><span class="lp-feature-icon lp-tone-mint"><i class="bi bi-calendar-check"></i></span>Reschedule or cancel anytime</div></div>
      </div>
    </div>
  </div>
</section>
</main>

<footer class="lp-footer py-5">
  <div class="container-xl">
    <div class="row g-4">
      <div class="col-md-5"><img src="assets/img/logo-white.png" alt="Little Paws" class="lp-logo mb-3"><p class="small m-0">A web-based appointment reservation system for pet clinics.</p></div>
<div class="col-md-4"><h2 class="h6 text-white">Clinic hours</h2> <p class="small m-0">Monday to Saturday, 9:00 AM to 5:00 PM<br>Closed on Sundays<br>Brgy. Sample, Biñan City, Laguna<br>0975 883 2589 · hello@littlepaws.com</p></div>      <div class="col-md-3"><h2 class="h6 text-white">Account</h2><a class="d-block small" href="login.php">Log in</a><a class="d-block small" href="login.php?tab=register">Create an account</a></div>
    </div>
  </div>
</footer>
<?php require __DIR__ . '/includes/footer.php'; ?>
