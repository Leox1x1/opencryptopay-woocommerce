(() => {
  const settings = window.wc.wcSettings.getSetting('opencryptopay_data', {})
  if (!settings.title) return
  const content = window.wp.element.createElement('p', null, settings.description)
  window.wc.wcBlocksRegistry.registerPaymentMethod({
    name: 'opencryptopay',
    label: settings.title,
    ariaLabel: settings.title,
    content,
    edit: content,
    canMakePayment: () => true,
    supports: { features: settings.supports }
  })
})()
