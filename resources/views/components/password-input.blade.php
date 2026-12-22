@props(['name' => 'password', 'placeholder' => '', 'autocomplete' => 'new-password', 'minlength' => 8, 'maxlength' => 64])

<span class="pw-wrap">
    <input type="password" name="{{ $name }}" autocomplete="{{ $autocomplete }}"
           minlength="{{ $minlength }}" maxlength="{{ $maxlength }}"
           placeholder="{{ $placeholder }}" {{ $attributes }}>
    <button type="button" class="pw-gen" data-generate-password>Generate</button>
</span>

@once
<script>
    (function () {
        var letters = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        var digits = '23456789';
        var chars = letters + digits;

        function randomInt(max) {
            if (window.crypto && window.crypto.getRandomValues) {
                var buffer = new Uint32Array(1);
                window.crypto.getRandomValues(buffer);
                return buffer[0] % max;
            }

            return Math.floor(Math.random() * max);
        }

        function makePassword(length) {
            // Start with one letter and one number, then fill the rest.
            var value = letters.charAt(randomInt(letters.length)) + digits.charAt(randomInt(digits.length));

            while (value.length < length) {
                value += chars.charAt(randomInt(chars.length));
            }

            return value;
        }

        document.addEventListener('click', function (event) {
            var target = event.target;
            var button = target && target.closest ? target.closest('[data-generate-password]') : null;

            if (!button) {
                return;
            }

            var wrap = button.closest('.pw-wrap');
            var input = wrap ? wrap.querySelector('input') : null;

            if (!input) {
                return;
            }

            input.value = makePassword(16);
            input.type = 'text';
            input.focus();
            input.select();
        });
    })();
</script>
@endonce
