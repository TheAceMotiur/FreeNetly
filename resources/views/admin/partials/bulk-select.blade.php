<script>
(function () {
    var selectAll = document.querySelector('[data-select-all]');
    var boxes = document.querySelectorAll('input[name="ids[]"][form="bulk-form"]');

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            boxes.forEach(function (box) { box.checked = selectAll.checked; });
        });
    }

    var exportButton = document.querySelector('[data-export-selected]');

    if (exportButton) {
        exportButton.addEventListener('click', function () {
            var ids = [];

            boxes.forEach(function (box) {
                if (box.checked) ids.push(box.value);
            });

            if (ids.length === 0) {
                alert('Tick at least one item to export.');
                return;
            }

            var url = new URL(exportButton.getAttribute('data-base'), window.location.origin);

            ids.forEach(function (id) { url.searchParams.append('ids[]', id); });
            window.location.href = url.toString();
        });
    }
})();
</script>
