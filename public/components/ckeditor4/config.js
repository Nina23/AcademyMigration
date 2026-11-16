CKEDITOR.dtd.$removeEmpty.span = 0;
CKEDITOR.dtd.$removeEmpty.i = 0;

// Get the local pages for making links to CMS pages.
var localPages = null;
axios
    .get('/api/pages/links-for-editor')
    .then((response) => {
        localPages = response.data;
    })
    .catch((error) => {
        alertify.error('An error occurred while loading the local pages for the editor.');
    });

// dialogDefinition
CKEDITOR.on('dialogDefinition', function(event) {
    var editor = event.editor;
    var dialogDefinition = event.data.definition;
    var dialogName = event.data.name;

    var cleanUpFuncRef = CKEDITOR.tools.addFunction(function() {
        $('#filepicker')
            .data('CKEditorCleanUpFuncNum', 0)
            .data('CKEditorFuncNum', 0);
        $('html, body').removeClass('noscroll');
    });

    var tabCount = dialogDefinition.contents.length;
    for (var i = 0; i < tabCount; i++) {
        var browseButton = dialogDefinition.contents[i].get('browse');

        if (browseButton !== null) {
            browseButton.hidden = false;
            browseButton.onClick = function(dialog, i) {
                editor._.filebrowserSe = this;

                new Vue({
                    data: {
                        options: {
                            modal: true,
                            dropzone: false,
                            multiple: false,
                            single: true,
                            overlay: false,
                            open: true,
                        },
                    },
                    created() {
                        window.EventBus.$emit('openFilepickerForCKEditor', this.options);
                    },
                });

                $('#filepicker')
                    .data('CKEditorCleanUpFuncNum', cleanUpFuncRef)
                    .data('CKEditorFuncNum', CKEDITOR.instances[event.editor.name]._.filebrowserFn);
            };
        }
    }
});

// Akademija production fix (kept on purpose, see UPGRADE_PLAN "Hand-made changes that a build must not lose"):
// allowedContent = true turns off CKEditor's content filter, so images keep their style / width / height
// attributes (and other HTML is saved as entered); $removeEmpty = false keeps empty elements (e.g. icon <i>, <span>).
// webpack.mix.js does not copy this file, so a build does not overwrite it.
CKEDITOR.editorConfig = function(config) {
    // Define changes to default configuration here.

    config.allowedContent = true;
    CKEDITOR.dtd.$removeEmpty = false;

    // whatever
};
