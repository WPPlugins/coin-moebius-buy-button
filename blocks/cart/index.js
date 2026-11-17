(function (blocks, element, blockEditor, components, i18n, apiFetch) {
  const el = element.createElement;
  const useState = element.useState;
  const useEffect = element.useEffect;
  const __ = i18n.__;

  blocks.registerBlockType('coin-moebius/cart', {
    edit: function (props) {
      const attributes = props.attributes;
      const blockProps = blockEditor.useBlockProps();
      const state = useState(null);
      const catalog = state[0];

      useEffect(function () {
        apiFetch({ path: '/coin-moebius/v1/products' })
          .then(state[1])
          .catch(function () {
            state[1]({ connected: false, cartEnabled: false, error: '' });
          });
      }, []);

      const inspector = el(
        blockEditor.InspectorControls,
        null,
        el(
          components.PanelBody,
          { title: __('Cart', 'coin-moebius-buy-button') },
          el(components.TextControl, {
            label: __('Cart text', 'coin-moebius-buy-button'),
            help: __(
              'Leave this empty to use the cart text from your store settings.',
              'coin-moebius-buy-button',
            ),
            value: attributes.label,
            onChange: function (value) {
              props.setAttributes({ label: value });
            },
            __nextHasNoMarginBottom: true,
          }),
        ),
      );

      let notice = null;
      if (catalog && !catalog.connected) {
        notice = __('Connect your store to show the cart.', 'coin-moebius-buy-button');
      } else if (catalog && !catalog.cartEnabled) {
        notice = __(
          'The cart is off for this store. Turn it on in your Coin Moebius dashboard under Store settings.',
          'coin-moebius-buy-button',
        );
      }

      return el(
        'div',
        blockProps,
        inspector,
        el(
          'span',
          { className: 'coin-moebius-editor-button' },
          attributes.label || __('Cart', 'coin-moebius-buy-button'),
        ),
        notice ? el('span', { className: 'coin-moebius-editor-note' }, notice) : null,
      );
    },
    save: function () {
      return null;
    },
  });
})(
  window.wp.blocks,
  window.wp.element,
  window.wp.blockEditor,
  window.wp.components,
  window.wp.i18n,
  window.wp.apiFetch,
);
