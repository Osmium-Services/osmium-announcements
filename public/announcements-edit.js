(function () {
    'use strict';

    const config = window.OsmiumAnnouncementsConfig || {};
    const actionUrl = config.basePath + 'announcements/action/';

    function byId(id) {
        return document.getElementById(id);
    }

    function show(kind, message) {
        const box = byId('announcementResult');
        box.className = 'alert alert-' + kind;
        box.textContent = message;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function clear() {
        const box = byId('announcementResult');
        box.className = 'alert d-none';
        box.textContent = '';
    }

    // The text is written in Summernote (loaded by the admin). Only a few tools: the server keeps just those tags anyway.
    const purifyConfig = { ALLOWED_TAGS: ['p', 'br', 'strong', 'b', 'em', 'i', 'ul', 'ol', 'li', 'a'], ALLOWED_ATTR: ['href'] };
    const bodyField = $('#announcementBody');
    bodyField.summernote({
        height: 220,
        disableDragAndDrop: true,
        toolbar: [
            ['style', ['bold', 'italic']],
            ['para', ['ul', 'ol']],
            ['insert', ['link']],
            ['view', ['codeview']]
        ],
        popover: { link: [['link', ['linkDialogShow', 'unlink']]] }
    });

    function showLinkFields() {
        const type = byId('announcementLinkType').value;
        byId('announcementLinkPageWrap').classList.toggle('d-none', type !== 'page');
        byId('announcementLinkUrlWrap').classList.toggle('d-none', type !== 'url');
    }

    function buildItem() {
        const id = byId('announcementId').value;
        return {
            csrf_token: window.csrfToken,
            action: Number(id) ? 'update' : 'create',
            id: Number(id),
            title: byId('announcementTitle').value,
            body: DOMPurify.sanitize(bodyField.summernote('code'), purifyConfig),
            link_type: byId('announcementLinkType').value,
            link_page_id: byId('announcementLinkPage').value,
            link_url: byId('announcementLinkUrl').value,
            button_text: byId('announcementButtonText').value,
            sort_order: byId('announcementSortOrder').value,
            schedule_start: byId('announcementScheduleStart').value,
            schedule_end: byId('announcementScheduleEnd').value,
            enabled: byId('announcementEnabled').checked
        };
    }

    // The admin's unsaved-changes warning reads window.hasUnsavedChanges. Its form tracker compares named fields and
    // this form has none, so compare what Save would send against what the page loaded with.
    function formValues() {
        const values = buildItem();
        delete values.csrf_token;
        return JSON.stringify(values);
    }

    function trackChanges() {
        window.hasUnsavedChanges = formValues() !== loadedValues;
    }

    async function handleSubmit(e) {
        e.preventDefault();
        clear();

        const button = byId('announcementSaveButton');
        button.disabled = true;

        try {
            const response = await fetch(actionUrl, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(buildItem()) });
            const result = await response.json();
            if (result.success) {
                // Go to the announcement by id: the page shows the same saved bar as every other edit screen
                window.hasUnsavedChanges = false;
                window.location.href = config.editUrl + '?id=' + result.id;
                return;
            }

            show('danger', result.error || 'Failed to save');
        } catch (error) {
            show('danger', 'An error occurred while saving');
        }
        button.disabled = false;
    }

    showLinkFields();
    const loadedValues = formValues();
    byId('announcementForm').addEventListener('input', trackChanges);
    byId('announcementForm').addEventListener('change', trackChanges);
    bodyField.on('summernote.change', trackChanges);
    byId('announcementLinkType').addEventListener('change', showLinkFields);
    byId('announcementForm').addEventListener('submit', handleSubmit);
})();
