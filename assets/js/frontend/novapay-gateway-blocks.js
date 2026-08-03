const settings_novapay_gateway = window.wc.wcSettings.getSetting( 'novapay-gateway_data', {} );
const label_novapay_gateway = window.wp.htmlEntities.decodeEntities( settings_novapay_gateway.title );
let icon_novapay_gateway = null;
if (settings_novapay_gateway.icon !== undefined) {
    icon_novapay_gateway =  window.wp.element.createElement("img", {
      src: '/wp-content/plugins/novapay-gateway-plugin/assets/images/novapay-logo.svg',
      alt: label_novapay_gateway,
      class: 'logo',
    });
}

const htmlToElem_novapay_gateway = (html ) => wp.element.RawHTML( { children: html } );

const Novapay_Gateway_Gateway = {
    name: 'novapay-gateway',
    label: window.wp.element.createElement(() =>
      window.wp.element.createElement(
        "span",
          {
              class: 'novapay-gateway-logo',
          },
          icon_novapay_gateway,
          window.wp.element.createElement("span", {class: 'description',}, label_novapay_gateway),
      )
    ),
    content: htmlToElem_novapay_gateway(settings_novapay_gateway.description),
    edit: htmlToElem_novapay_gateway(settings_novapay_gateway.description),
    canMakePayment: () => true,
    ariaLabel: '',
    supports: {
        features: settings_novapay_gateway.supports,
    },
};
window.wc.wcBlocksRegistry.registerPaymentMethod( Novapay_Gateway_Gateway );