(({ blocks, element, blockEditor, components, serverSideRender }) => {
  const el = element.createElement;
  const { InspectorControls, useBlockProps } = blockEditor;
  const { PanelBody, TextControl, TextareaControl } = components;
  const make = (name, title, icon, controls = []) => blocks.registerBlockType('forest-park/' + name, {
    apiVersion: 3, title, icon, category: 'widgets',
    supports: { html: false },
    edit: ({ attributes, setAttributes }) => el('div', useBlockProps(),
      controls.length ? el(InspectorControls, null, el(PanelBody, { title: 'Settings' }, controls.map(([key, label, long, help]) =>
        el(long ? TextareaControl : TextControl, { key, label, help, rows: long || undefined, value: attributes[key] ?? '', onChange: (v) => setAttributes({ [key]: v }), __nextHasNoMarginBottom: true })))) : null,
      el('div', { style: { pointerEvents: 'none' } }, el(serverSideRender, { block: 'forest-park/' + name, attributes }))),
    save: () => null,
  });
  make('latest', 'Latest Message', 'video-alt3');
  make('messages', 'All Messages', 'playlist-video');
  make('live', 'Live Stream', 'video-alt2');
  make('calendar', 'Church Calendar', 'calendar-alt', [['calendar', 'Calendar', 0, 'Leave empty for the main calendar, or paste a calendar’s ID from Sunday Bridge.']]);
  make('policy', 'App Policy', 'privacy', [['page', 'Which One', 0, 'privacy or terms. The words come from Sunday Bridge, so they always match the app.']]);
  make('studies', 'List of Posts', 'book', [['category', 'Category', 0, 'The category’s short name, like basic-bible-study.']]);
  make('form', 'Form', 'feedback', [
    ['title', 'Form Name', 0, 'Shown under Form Replies, not on the page.'],
    ['fields', 'Fields, One per Line', 14, 'Add * when it must be filled in. After a | say what it is: email, phone, long, list, pick one or pick any, and half to share a line. Choices go after another |, split by semicolons. Example: Do you need childcare?* | pick one | Yes; No'],
    ['button', 'Button'],
    ['to', 'Email Replies To', 0, 'Leave empty to use the church email in Settings › Church Info.'],
    ['thanks', 'Message After Sending', 3],
  ]);
})(window.wp);
