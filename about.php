<?php
require 'lib/bootstrap.php';
$title = 'About';
require 'partials/header.php';
?>
  <section class="page-banner">
    <h1>About the salon Bloom</h1>
  </section>

  <main class="section">
    <div class="container">
      <div class="details">
        <img class="details-img" src="images/team.jpg" alt="Bloom salon team">
        <div>
          <h2 class="section-title">Beauty without the fuss</h2>
          <p>Bloom — a beauty salon where you can choose a service, a stylist and a convenient time online in a couple of minutes.</p>
          <ul>
            <li>Experienced stylists rated by real clients</li>
            <li>Haircuts, coloring, manicure, facials and makeup</li>
            <li>Online booking and an up-to-date schedule</li>
          </ul>
          <a href="services.php" class="btn">Choose a service</a>
        </div>
      </div>

      <section id="contact" style="margin-top:70px">
        <h2 class="section-title">Contacts</h2>
        <div class="features">
          <div class="feature">
            <h3>Address</h3>
            <p>Astana, Primernaya St., 1</p>
          </div>
          <div class="feature">
            <h3>Phone</h3>
            <p><a href="tel:+77770000000">+7 777 000 00 00</a></p>
          </div>
          <div class="feature">
            <h3>Opening hours</h3>
            <p>Daily 10:00 – 20:00</p>
          </div>
        </div>
      </section>
    </div>
  </main>
<?php require 'partials/footer.php'; ?>
