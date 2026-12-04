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

    // Picture drop zone: the chosen file stays in the hidden file input and is sent when the announcement is saved
    const zone = byId('announcementPictureZone');
    const pictureInput = byId('announcementImage');
    const preview = zone.querySelector('.announcement-picture-preview');
    const empty = zone.querySelector('.announcement-picture-empty');
    const removeButton = zone.querySelector('.announcement-picture-remove');
    let currentPicture = config.currentPicture || '';
    let removeSaved = false; // The picture is optional: Remove on the saved one takes it away on Save
    let objectUrl = null;

    function showPicture(src) {
        if (objectUrl && src !== objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }
        preview.classList.toggle('d-none', !src);
        empty.classList.toggle('d-none', !!src);
        removeButton.classList.toggle('d-none', !src);
        if (src) preview.src = src;
    }

    function choosePicture(file) {
        if (!file) return;
        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
            show('danger', 'Drop a JPG, PNG or WebP picture.');
            return;
        }

        clear();
        const transfer = new DataTransfer();
        transfer.items.add(file);
        pictureInput.files = transfer.files;
        objectUrl = URL.createObjectURL(file);
        showPicture(objectUrl);
    }

    function initPictureZone() {
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(function (name) {
            zone.addEventListener(name, function (e) {
                e.preventDefault();
                e.stopPropagation();
            });
        });
        ['dragenter', 'dragover'].forEach(function (name) {
            zone.addEventListener(name, function () { zone.classList.add('drag-active'); });
        });
        ['dragleave', 'drop'].forEach(function (name) {
            zone.addEventListener(name, function () { zone.classList.remove('drag-active'); });
        });
        zone.addEventListener('drop', function (e) { choosePicture(e.dataTransfer.files[0]); });
        zone.addEventListener('click', function (e) {
            if (!e.target.closest('.announcement-picture-remove')) pictureInput.click();
        });
        pictureInput.addEventListener('change', function () { choosePicture(pictureInput.files[0]); });
        removeButton.addEventListener('click', function (e) {
            e.stopPropagation();
            const chosen = pictureInput.files.length > 0;
            pictureInput.value = '';
            if (!chosen) {
                removeSaved = true;
                currentPicture = '';
            }
            showPicture(currentPicture);
        });
        showPicture(currentPicture);
    }

    function showLinkFields() {
        const type = byId('announcementLinkType').value;
        byId('announcementLinkPageWrap').classList.toggle('d-none', type !== 'page');
        byId('announcementLinkUrlWrap').classList.toggle('d-none', type !== 'url');
    }

    // Multipart throughout: the picture travels with the details, and the token goes in the form like any other field
    function buildItem() {
        const id = byId('announcementId').value;
        const form = new FormData();
        form.append('csrf_token', window.csrfToken);
        form.append('action', Number(id) ? 'update' : 'create');
        form.append('id', id);
        form.append('title', byId('announcementTitle').value);
        form.append('body', DOMPurify.sanitize(bodyField.summernote('code'), purifyConfig));
        form.append('link_type', byId('announcementLinkType').value);
        form.append('link_page_id', byId('announcementLinkPage').value);
        form.append('link_url', byId('announcementLinkUrl').value);
        form.append('button_text', byId('announcementButtonText').value);
        form.append('sort_order', byId('announcementSortOrder').value);
        form.append('schedule_start', byId('announcementScheduleStart').value);
        form.append('schedule_end', byId('announcementScheduleEnd').value);
        form.append('enabled', byId('announcementEnabled').checked ? '1' : '');
        form.append('remove_image', removeSaved ? '1' : '');

        const image = pictureInput.files[0];
        if (image) form.append('image', image);

        return form;
    }

    // The admin's unsaved-changes warning reads window.hasUnsavedChanges. Its form tracker compares named fields and
    // this form has none, so compare what Save would send against what the page loaded with.
    function formValues() {
        const values = {};
        for (const [key, value] of buildItem().entries()) {
            if (key === 'csrf_token') continue;
            values[key] = value instanceof File ? value.name + ':' + value.size : value;
        }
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
            const response = await fetch(actionUrl, { method: 'POST', body: buildItem() });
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

    initPictureZone();
    showLinkFields();
    const loadedValues = formValues();
    byId('announcementForm').addEventListener('input', trackChanges);
    byId('announcementForm').addEventListener('change', trackChanges);
    bodyField.on('summernote.change', trackChanges);
    removeButton.addEventListener('click', trackChanges);
    byId('announcementLinkType').addEventListener('change', showLinkFields);
    byId('announcementForm').addEventListener('submit', handleSubmit);
})();
