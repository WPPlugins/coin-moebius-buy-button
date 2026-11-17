(function (blocks, element, blockEditor, components, i18n, apiFetch) {
  const el = element.createElement;
  const useState = element.useState;
  const useEffect = element.useEffect;
  const __ = i18n.__;

  function useCatalog() {
    const state = useState(null);
    useEffect(function () {
      apiFetch({ path: '/coin-moebius/v1/products' })
        .then(state[1])
        .catch(function () {
          state[1]({
            connected: false,
            products: [],
            error: __('Your products could not be loaded.', 'coin-moebius-buy-button'),
            settingsUrl: '',
          });
        });
    }, []);
    return state[0];
  }

  function settingsLink(catalog) {
    return catalog.settingsUrl
      ? el(
          'a',
          { href: catalog.settingsUrl },
          __('Open Coin Moebius settings', 'coin-moebius-buy-button'),
        )
      : null;
  }

  function productOptions(catalog) {
    return [{ value: '', label: __('Choose a product', 'coin-moebius-buy-button') }].concat(
      catalog.products.map(function (product) {
        return { value: product.ref, label: product.label };
      }),
    );
  }

  blocks.registerBlockType('coin-moebius/buy-button', {
    edit: function (props) {
      const attributes = props.attributes;
      const catalog = useCatalog();
      const blockProps = blockEditor.useBlockProps();

      if (!catalog) {
        return el('div', blockProps, el(components.Spinner));
      }

      if (!catalog.connected || catalog.error) {
        return el(
          'div',
          blockProps,
          el(
            components.Placeholder,
            { icon: 'cart', label: __('Coin Moebius Buy Button', 'coin-moebius-buy-button') },
            el(
              'p',
              null,
              catalog.error ||
                __('Connect your store to choose a product.', 'coin-moebius-buy-button'),
            ),
            settingsLink(catalog),
          ),
        );
      }

      const picker = el(components.SelectControl, {
        label: __('Product', 'coin-moebius-buy-button'),
        value: attributes.product,
        options: productOptions(catalog),
        onChange: function (value) {
          props.setAttributes({ product: value });
        },
        __nextHasNoMarginBottom: true,
      });

      const inspector = el(
        blockEditor.InspectorControls,
        null,
        el(
          components.PanelBody,
          { title: __('Button', 'coin-moebius-buy-button') },
          picker,
          el(components.TextControl, {
            label: __('Button text', 'coin-moebius-buy-button'),
            help: __('Leave this empty to show the word Buy.', 'coin-moebius-buy-button'),
            value: attributes.label,
            onChange: function (value) {
              props.setAttributes({ label: value });
            },
            __nextHasNoMarginBottom: true,
          }),
        ),
      );

      if (!attributes.product) {
        return el(
          'div',
          blockProps,
          inspector,
          el(
            components.Placeholder,
            { icon: 'cart', label: __('Coin Moebius Buy Button', 'coin-moebius-buy-button') },
            catalog.products.length
              ? picker
              : el(
                  'p',
                  null,
                  __(
                    'Your store has no products yet. Add one in your Coin Moebius dashboard.',
                    'coin-moebius-buy-button',
                  ),
                ),
          ),
        );
      }

      const chosen = catalog.products.filter(function (product) {
        return product.ref === attributes.product;
      })[0];

      return el(
        'div',
        blockProps,
        inspector,
        el('span', { className: 'coin-moebius-editor-button' }, attributes.label || 'Buy'),
        el(
          'span',
          { className: 'coin-moebius-editor-note' },
          chosen
            ? chosen.label
            : __('This product is no longer in your store.', 'coin-moebius-buy-button'),
        ),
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
