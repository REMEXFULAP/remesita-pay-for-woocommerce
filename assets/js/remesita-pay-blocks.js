(function () {
  if (!window.wc || !window.wc.wcBlocksRegistry || !window.wc.wcSettings || !window.wp || !window.wp.element) {
    return;
  }

  var registerPaymentMethod = window.wc.wcBlocksRegistry.registerPaymentMethod;
  var getSetting = window.wc.wcSettings.getSetting;
  var createElement = window.wp.element.createElement;
  var decodeEntities = (window.wp.htmlEntities && window.wp.htmlEntities.decodeEntities) || function (s) { return s; };

  var settings = getSetting('remesita-pay_data', {});
  var labelText = decodeEntities(settings.title || 'RemesitaPay');
  var descriptionText = decodeEntities(
    settings.description || 'Pay securely with your Remesita Wallet and supported payment methods.'
  );

  function Label() {
    var children = [createElement('span', { key: 'label' }, labelText)];
    if (settings.icon) {
      children.push(
        createElement('img', {
          key: 'icon',
          src: settings.icon,
          alt: labelText,
          style: { height: '22px', width: 'auto', marginLeft: '8px', verticalAlign: 'middle' }
        })
      );
    }
    return createElement('span', { style: { display: 'inline-flex', alignItems: 'center' } }, children);
  }

  function Content() {
    return createElement('div', null, descriptionText);
  }

  registerPaymentMethod({
    name: 'remesita-pay',
    label: createElement(Label, null),
    content: createElement(Content, null),
    edit: createElement(Content, null),
    canMakePayment: function () { return true; },
    ariaLabel: labelText,
    supports: {
      features: settings.supports || ['products', 'refunds']
    }
  });
})();
