// TinyMCE configuration utilities
export const TINYMCE_CONFIG = {
    // Inlined by Vite at build time (Docker build arg). No hardcoded fallback:
    // shipping someone else's cloud key silently is worse than a visible warning.
    apiKey: import.meta.env.VITE_TINYMCE_API_KEY ?? '',

    // Default editor configuration
    getDefaultConfig: (height: number = 150) => ({
        height,
        menubar: false,
        plugins: [
            'advlist',
            'autolink',
            'lists',
            'link',
            'image',
            'charmap',
            'preview',
            'anchor',
            'searchreplace',
            'visualblocks',
            'code',
            'fullscreen',
            'insertdatetime',
            'media',
            'table',
            'help',
            'wordcount',
        ],
        toolbar:
            'undo redo | blocks | ' +
            'bold italic underline | alignleft aligncenter ' +
            'alignright alignjustify | bullist numlist outdent indent | ' +
            'removeformat | code | help',
        content_style: "body { font-family:'Be Vietnam Pro',sans-serif; font-size:14px; line-height:1.5; }",
        skin: 'oxide',
        content_css: 'default',
        branding: false,
        resize: true,
        statusbar: false,
        block_formats: 'Paragraph=p; Header 1=h1; Header 2=h2; Header 3=h3; Header 4=h4; Header 5=h5; Header 6=h6;',
        style_formats: [
            { title: 'Bold text', inline: 'b' },
            { title: 'Example 1', inline: 'span', classes: 'example1' },
            { title: 'Example 2', inline: 'span', classes: 'example2' },
            { title: 'Table styles' },
            { title: 'Table row 1', selector: 'tr', classes: 'tablerow1' },
        ],
    }),
};
