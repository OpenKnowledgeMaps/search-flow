// Support custom placeholder text via x-placeholder
const PlaceholderPlugin = () => {
  return {
    wrapComponents: {
      JsonSchema_string: (Original, system) => (props) => {
        const { React } = system;
        const wrapperRef = React.useRef(null);

        // Support both Immutable Maps and plain JS objects
        const schema = props.schema;
        const placeholder =
          schema && typeof schema.get === "function"
            ? schema.get("x-placeholder")
            : schema?.["x-placeholder"];

        React.useEffect(() => {
          if (placeholder && wrapperRef.current) {
            const input = wrapperRef.current.querySelector("input");
            if (input) {
              input.setAttribute("placeholder", placeholder);
            }
          }
        }, [placeholder]);

        return React.createElement(
          "span",
          { ref: wrapperRef, style: { display: "contents" } },
          React.createElement(Original, props)
        );
      }
    }
  };
};

// Simplify array item button labels
const ArrayButtonTextPlugin = () => {
  return {
    wrapComponents: {
      JsonSchema_array: (Original, system) => (props) => {
        const React = system.React;
        const wrapperRef = React.useRef(null);

        React.useEffect(() => {
          if (wrapperRef.current) {
            const buttons = wrapperRef.current.querySelectorAll(
              "button.json-schema-form-item-add"
            );

            buttons.forEach((btn) => {
              // Replace "Add (string) item" or similar with "Add item"
              if (/^Add\s+\(.*\)\s+item$/.test(btn.textContent.trim())) {
                btn.textContent = "Add item";
              }
            });
          }
        });

        return React.createElement(
          "div",
          { ref: wrapperRef },
          React.createElement(Original, props)
        );
      }
    }
  };
};

// Initialise Swagger UI with the specified YAML file
function initSwagger(yamlUrl) {
  window.addEventListener("load", function () {
    let serversOverridden = false;

    const ui = SwaggerUIBundle({
      url: yamlUrl + "?v=" + new Date().getTime(), // Cache busting
      dom_id: "#swagger-ui",
      deepLinking: true,

      presets: [
        SwaggerUIBundle.presets.apis,
        SwaggerUIStandalonePreset
      ],

      plugins: [
        SwaggerUIBundle.plugins.DownloadUrl,
        PlaceholderPlugin,
        ArrayButtonTextPlugin
      ],

      onComplete: function () {
        // Override servers with server-specific configuration
        if (window.swaggerServers && !serversOverridden) {
          serversOverridden = true;

          const spec = ui.specSelectors.specJson().toJS();
          spec.servers = window.swaggerServers;
          ui.specActions.updateJsonSpec(spec);
        }
      }
    });

    window.ui = ui;
  });
}