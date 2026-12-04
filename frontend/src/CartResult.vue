<script setup>
import { deliveryLabels, money } from './format.js'

defineProps({
  result: { type: Object, required: true },
  products: { type: Object, required: true },
  sellers: { type: Object, required: true },
})

function promoDescription(promo) {
  switch (promo.status) {
    case 'applied': return `Промокод ${promo.code} применён. Скидка ${promo.percent}%.`
    case 'unknown': return `Промокод ${promo.code} не найден.`
    case 'inactive': return `Промокод ${promo.code} сейчас не действует.`
    case 'minimum_not_met': return `Промокод ${promo.code} действует при сумме от ${money(promo.minimum_subtotal)} до скидки по промокоду.`
    default: return 'Промокод не указан.'
  }
}
</script>

<template>
  <div class="result">
    <dl class="result-totals">
      <div class="grand-total" role="status">
        <dt>К оплате</dt>
        <dd>{{ money(result.total) }}</dd>
      </div>
      <div><dt>Товары до промокода</dt><dd>{{ money(result.subtotal_before_promo) }}</dd></div>
      <div><dt>Товары после скидок</dt><dd>{{ money(result.subtotal) }}</dd></div>
      <div><dt>{{ deliveryLabels[result.delivery.method] }} доставка</dt><dd>{{ money(result.delivery.amount) }}</dd></div>
      <div v-if="result.gift"><dt>Подарок · {{ result.gift.name }}</dt><dd>{{ money(result.gift.amount) }}</dd></div>
    </dl>
    <p class="promo-status">{{ promoDescription(result.promo) }}</p>

    <section class="result-section" aria-labelledby="discounts-heading">
      <h3 id="discounts-heading">Товары и скидки</h3>
      <ul class="result-list">
        <li v-for="line in result.lines" :key="line.product_id" class="result-item">
          <strong>{{ products[line.product_id] ?? line.product_id }}</strong>
          <p class="muted">{{ line.quantity }} шт. · {{ money(line.unit_price) }} за шт.</p>
          <dl>
            <div><dt>Без скидок</dt><dd>{{ money(line.original_total) }}</dd></div>
            <div><dt>Скидка категории</dt><dd>{{ money(line.category_discount) }}</dd></div>
            <div><dt>Скидка за регистрацию</dt><dd>{{ money(line.registration_discount) }}</dd></div>
            <div><dt>Скидка по промокоду</dt><dd>{{ money(line.promo_discount) }}</dd></div>
            <div class="line-total"><dt>Итого за товар</dt><dd>{{ money(line.total) }}</dd></div>
          </dl>
        </li>
      </ul>
    </section>

    <section class="result-section" aria-labelledby="payments-heading">
      <h3 id="payments-heading">Платежи продавцам</h3>
      <ul class="result-list">
        <li v-for="payment in result.payments" :key="payment.seller_id" class="result-item">
          <strong>{{ sellers[payment.seller_id] ?? payment.seller_id }}</strong>
          <dl>
            <div><dt>Товары</dt><dd>{{ money(payment.items_total) }}</dd></div>
            <div><dt>Доля доставки</dt><dd>{{ money(payment.delivery_amount) }}</dd></div>
            <div class="line-total"><dt>Платёж</dt><dd>{{ money(payment.amount) }}</dd></div>
          </dl>
        </li>
      </ul>
    </section>
  </div>
</template>
