<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import CartResult from './CartResult.vue'
import { deliveryLabels, money } from './format.js'

const products = ref([])
const sellers = ref([])
const catalogLoading = ref(true)
const catalogError = ref('')
const selectedProduct = ref('')
const items = ref([])
const registered = ref(false)
const delivery = ref('standard')
const promoCode = ref('')
const calculating = ref(false)
const result = ref(null)
const calculationError = ref('')
const fieldErrors = ref({})
let formVersion = 0

const productNames = computed(() => Object.fromEntries(products.value.map(({ id, name }) => [id, name])))
const sellerNames = computed(() => Object.fromEntries(sellers.value.map(({ id, name }) => [id, name])))
const selectedItem = computed(() => items.value.find((item) => item.product_id === selectedProduct.value))
const canAdd = computed(() => selectedProduct.value && (selectedItem.value
  ? selectedItem.value.quantity < 999
  : items.value.length < 100))

watch([items, registered, delivery, promoCode], () => {
  formVersion += 1
  result.value = null
  calculationError.value = ''
  fieldErrors.value = {}
}, { deep: true, flush: 'sync' })

async function loadCatalog() {
  catalogLoading.value = true
  catalogError.value = ''
  try {
    const response = await fetch('/api/catalog', { headers: { Accept: 'application/json' } })
    if (!response.ok) throw new Error()
    const catalog = await response.json()
    products.value = catalog.products
    sellers.value = catalog.sellers
  } catch {
    catalogError.value = 'Не удалось загрузить каталог.'
  } finally {
    catalogLoading.value = false
  }
}

function addProduct() {
  if (!canAdd.value) return
  if (selectedItem.value) {
    selectedItem.value.quantity = Math.max(1, Math.floor(selectedItem.value.quantity) + 1)
    return
  }

  items.value.push({ product_id: selectedProduct.value, quantity: 1 })
}

function fieldLabel(field) {
  const labels = {
    items: 'Товары',
    registered: 'Регистрация',
    delivery_method: 'Способ доставки',
    promo_code: 'Промокод',
  }
  const itemField = /^items\.(\d+)(?:\.(quantity|product_id))?$/.exec(field)
  if (!itemField) return labels[field] ?? field
  const item = items.value[Number(itemField[1])]
  const name = productNames.value[item?.product_id] ?? `Позиция ${Number(itemField[1]) + 1}`
  return itemField[2] === 'quantity' ? `${name}, количество` : name
}

async function calculate() {
  if (calculating.value || !items.value.length) return

  const requestVersion = formVersion
  calculating.value = true
  result.value = null
  calculationError.value = ''
  fieldErrors.value = {}

  try {
    const response = await fetch('/api/cart/calculate', {
      method: 'POST',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({
        items: items.value,
        registered: registered.value,
        delivery_method: delivery.value,
        promo_code: promoCode.value || null,
      }),
    })

    if (!response.ok && response.status !== 422) {
      if (requestVersion === formVersion) {
        calculationError.value = `Не удалось рассчитать корзину (HTTP ${response.status}). Повторите попытку.`
      }
      return
    }

    const data = await response.json()
    if (requestVersion !== formVersion) return

    if (response.status === 422) {
      calculationError.value = 'Проверьте данные корзины.'
      fieldErrors.value = data.errors ?? {}
      return
    }

    result.value = data
  } catch {
    if (requestVersion === formVersion) {
      calculationError.value = 'Не удалось получить расчёт. Повторите попытку.'
    }
  } finally {
    calculating.value = false
  }
}

onMounted(loadCatalog)
</script>

<template>
  <main class="page">
    <header class="page-header">
      <h1>Расчёт корзины</h1>
    </header>

    <div class="layout">
      <form class="cart-form" novalidate @submit.prevent="calculate">
        <section class="panel" aria-labelledby="products-heading">
          <h2 id="products-heading">Товары</h2>
          <p v-if="catalogLoading" class="muted" role="status">Загружаем каталог...</p>
          <div v-else-if="catalogError" class="error-box">
            <p role="alert">{{ catalogError }}</p>
            <button type="button" class="secondary" @click="loadCatalog">Повторить загрузку</button>
          </div>
          <template v-else>
            <div class="picker">
              <label>
                Товар из каталога
                <select v-model="selectedProduct">
                  <option disabled value="">Выберите товар</option>
                  <option v-for="product in products" :key="product.id" :value="product.id">
                    {{ product.name }} · {{ money(product.unit_price) }}
                  </option>
                </select>
              </label>
              <button type="button" class="secondary" :disabled="!canAdd" @click="addProduct">Добавить</button>
            </div>

            <p v-if="!items.length" class="empty">Корзина пуста. Добавьте товар из каталога.</p>
            <ul v-else class="cart-items">
              <li v-for="(item, index) in items" :key="item.product_id" class="cart-item">
                <strong>{{ productNames[item.product_id] }}</strong>
                <label>
                  Количество
                  <input
                    v-model.number="item.quantity"
                    type="number"
                    min="1"
                    max="999"
                    step="1"
                    :aria-label="`Количество: ${productNames[item.product_id]}`"
                    :aria-invalid="fieldErrors[`items.${index}.quantity`] ? 'true' : undefined"
                    :aria-describedby="fieldErrors[`items.${index}.quantity`] ? `error-items.${index}.quantity` : undefined"
                  >
                </label>
                <button
                  type="button"
                  class="remove"
                  :aria-label="`Удалить: ${productNames[item.product_id]}`"
                  @click="items.splice(index, 1)"
                >Удалить</button>
              </li>
            </ul>
          </template>
        </section>

        <section class="panel" aria-labelledby="options-heading">
          <h2 id="options-heading">Условия заказа</h2>
          <div class="options">
            <label>
              Способ доставки
              <select v-model="delivery">
                <option v-for="(label, method) in deliveryLabels" :key="method" :value="method">{{ label }}</option>
              </select>
            </label>
            <label>
              Промокод
              <input
                v-model="promoCode"
                type="text"
                autocomplete="off"
                placeholder="Введите код"
                :aria-invalid="fieldErrors.promo_code ? 'true' : undefined"
                :aria-describedby="fieldErrors.promo_code ? 'error-promo_code' : undefined"
              >
            </label>
          </div>
          <label class="checkbox"><input v-model="registered" type="checkbox"> Покупатель зарегистрирован</label>

          <div v-if="calculationError" class="error-box" role="alert">
            <p>{{ calculationError }}</p>
            <ul v-if="Object.keys(fieldErrors).length">
              <li v-for="(messages, field) in fieldErrors" :id="`error-${field}`" :key="field">
                <strong>{{ fieldLabel(field) }}</strong> {{ messages.join(' ') }}
              </li>
            </ul>
          </div>

          <button type="submit" class="primary" :disabled="!items.length || calculating">Рассчитать корзину</button>
        </section>
      </form>

      <section class="panel summary" aria-labelledby="result-heading">
        <h2 id="result-heading">Результат расчёта</h2>
        <p class="empty" role="status" v-if="calculating">Рассчитываем корзину...</p>
        <CartResult v-else-if="result" :result="result" :products="productNames" :sellers="sellerNames" />
        <p v-else class="empty">{{ items.length ? 'Нажмите «Рассчитать корзину», чтобы увидеть итог.' : 'Итог появится после расчёта корзины.' }}</p>
      </section>
    </div>
  </main>
</template>
