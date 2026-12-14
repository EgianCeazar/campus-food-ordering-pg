<?php
$ui = $GLOBALS['UI'] ?? ['shell' => 'customer', 'role' => 'guest', 'cart' => 0, 'path' => ''];
$appName = $GLOBALS['CONFIG']['app']['name'] ?? 'Campus Food';
$tab = fn (string $href) => $ui['path'] === $href ? ' class="active" aria-current="page"' : '';
?>
<?php if ($ui['shell'] === 'portal'): ?>
    </main>
  </div>
</div>
<?php elseif ($ui['shell'] === 'auth'): ?>
</main>
<?php else: ?>
</main>
<footer class="site-footer">
  <div class="container">
    <div class="footer-grid">
      <div>
        <a class="brand" href="<?= e(url('/index.php')) ?>"><?= brand_mark() ?><span class="brand-text"><span class="brand-name"><?= e($appName) ?></span><span class="brand-sub">PUP campus pickup</span></span></a>
        <p class="footer-about">Order ahead from the stalls on campus, pay with GCash or cash, and pick up your food without waiting in line.</p>
      </div>
      <div>
        <h4>Order</h4>
        <ul>
          <li><a href="<?= e(url('/index.php')) ?>">All stalls</a></li>
          <li><a href="<?= e(url('/index.php', ['cat' => 'Silog Meals'])) ?>">Silog meals</a></li>
          <li><a href="<?= e(url('/index.php', ['cat' => 'Drinks'])) ?>">Drinks</a></li>
          <li><a href="<?= e(url('/orders.php')) ?>">My orders</a></li>
        </ul>
      </div>
      <div>
        <h4>Help</h4>
        <ul>
          <li><a href="<?= e(url('/help.php')) ?>">How ordering works</a></li>
          <li><a href="<?= e(url('/help.php')) ?>#payment">Paying with GCash</a></li>
          <li><a href="<?= e(url('/help.php')) ?>#cancel">Cancelling an order</a></li>
          <li><a href="<?= e(url('/help.php')) ?>#unclaimed">Unclaimed orders</a></li>
        </ul>
      </div>
      <div>
        <h4>Stall partners</h4>
        <ul>
          <li><a href="<?= e(url('/login.php')) ?>">Vendor log in</a></li>
          <li><a href="<?= e(url('/help.php')) ?>#partners">Sell on <?= e($appName) ?></a></li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <span>© <?= date('Y') ?> <?= e($appName) ?> · Polytechnic University of the Philippines</span>
      <span>Same-day pickup only · All times are Philippine time</span>
    </div>
  </div>
</footer>
<?php if ($ui['role'] === 'customer'): ?>
<nav class="tabbar" aria-label="Quick links">
  <a href="<?= e(url('/index.php')) ?>"<?= $tab('/index.php') ?>><?= icon('home') ?>Home</a>
  <a href="<?= e(url('/orders.php')) ?>"<?= $tab('/orders.php') ?>><?= icon('receipt') ?>Orders</a>
  <a href="<?= e(url('/cart.php')) ?>"<?= $tab('/cart.php') ?>><?= icon('bag') ?>Cart<?php if ($ui['cart']): ?><span class="cart-count"><?= (int) $ui['cart'] ?></span><?php endif; ?></a>
  <a href="<?= e(url('/account.php')) ?>"<?= $tab('/account.php') ?>><?= icon('user') ?>Account</a>
</nav>
<?php endif; ?>
<?php endif; ?>
</body>
</html>
