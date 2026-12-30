document.addEventListener('DOMContentLoaded', function () {
    var link = document.querySelector('[data-exercise-requirements-link]');
    if (!link) {
        return;
    }

    var checkboxes = document.querySelectorAll('input[name="analyse_options[]"]');
    var baseHref = link.getAttribute('data-base-href');

    function updateRequirementsLink() {
        var url = new URL(baseHref, document.baseURI);
        checkboxes.forEach(function (checkbox) {
            if (checkbox.checked) {
                url.searchParams.append('analyse_options[]', checkbox.value);
            }
        });
        link.href = url.toString();
    }

    checkboxes.forEach(function (checkbox) {
        checkbox.addEventListener('change', updateRequirementsLink);
    });
    updateRequirementsLink();
});
