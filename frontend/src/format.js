const numberFormat = new Intl.NumberFormat('ru-RU')

export function money(value) {
  return `${numberFormat.format(value)} р`
}

export const deliveryLabels = {
  standard: 'Обычная',
  express: 'Экспресс',
}
