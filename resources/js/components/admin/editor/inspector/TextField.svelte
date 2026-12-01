<script lang="ts">
    import Field from '../../shared/Field.svelte';
    import { inputClass } from '../../shared/form-utils';

    let {
        id,
        label,
        value,
        oninput,
        type = 'text',
        hint = '',
        error = '',
        required = false,
        disabled = false,
        maxlength,
        placeholder,
        lines = false,
    }: {
        id: string;
        label: string;
        value: string;
        oninput: (value: string) => void;
        type?: 'text' | 'date' | 'time' | 'url';
        hint?: string;
        error?: string;
        required?: boolean;
        disabled?: boolean;
        maxlength?: number;
        placeholder?: string;
        /**
         * A one-line text that keeps line breaks: an auto-growing textarea where Shift+Enter (or a pasted newline)
         * starts a new line and Enter alone inserts nothing, as in an input.
         */
        lines?: boolean;
    } = $props();

    function onkeydown(event: KeyboardEvent) {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) event.preventDefault();
    }
</script>

<Field
    {label}
    {id}
    hint={lines ? [hint, 'Shift+Enter starts a new line.'].filter(Boolean).join(' ') : hint}
    {error}
    {required}
>
    {#snippet children(props)}
        {#if lines}
            <textarea
                {...props}
                rows={1}
                {value}
                {disabled}
                {maxlength}
                {placeholder}
                class={[inputClass, 'field-sizing-content resize-none', disabled && 'cursor-not-allowed opacity-60']}
                {onkeydown}
                oninput={(event) => oninput(event.currentTarget.value)}
            ></textarea>
        {:else}
            <input
                {...props}
                {type}
                {value}
                {disabled}
                {maxlength}
                {placeholder}
                class={[inputClass, disabled && 'cursor-not-allowed opacity-60']}
                oninput={(event) => oninput(event.currentTarget.value)}
            />
        {/if}
    {/snippet}
</Field>
