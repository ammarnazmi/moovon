document.addEventListener('alpine:init', () => {
    Alpine.data('JourneyForm', () => ({
        swap() {
            const { from, to } = this.$root.elements;
            const fromValue = from.value;

            $(from).val(to.value).trigger('change');
            $(to).val(fromValue).trigger('change');
        },
    }));
});
