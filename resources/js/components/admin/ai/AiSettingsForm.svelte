<script lang="ts">
    import { CircleCheck, CircleX, Loader2, PlugZap, Save, Trash2 } from '@lucide/svelte';
    import { untrack } from 'svelte';
    import { toast } from 'svelte-sonner';
    import { actions } from '@/lib/actions';
    import UnsavedChangesGuard from '../shared/UnsavedChangesGuard.svelte';
    import { unsavedChanges } from '../shared/unsaved-changes.svelte';
    import { actionForm } from '../shared/action-form.svelte';
    import Field from '../shared/Field.svelte';
    import { inputClass, primaryButtonClass, secondaryButtonClass } from '../shared/form-utils';
    import { cardClass, selectClass } from '../ui';

    type Provider = 'openai' | 'gemini' | 'anthropic' | 'openai-compatible';

    interface AiValues {
        provider: Provider;
        model: string;
        baseUrl: string;
        enabled: boolean;
        guidance: string;
        /** Whether a key is stored; the key itself never reaches the browser. */
        keySet: boolean;
        /** `••••` and the key's last four characters, or ''. */
        keyHint: string;
        /** Enabled and complete: the editors show AI writing. */
        configured: boolean;
    }

    let {
        values,
        providers,
    }: {
        values: AiValues;
        providers: { value: Provider; defaultModel: string }[];
    } = $props();

    const PROVIDER_LABELS: Record<Provider, string> = {
        openai: 'OpenAI (ChatGPT)',
        gemini: 'Google Gemini',
        anthropic: 'Anthropic Claude',
        'openai-compatible': 'OpenAI-compatible (OpenRouter, Groq, Ollama …)',
    };

    const initial = untrack(() => values);
    let provider = $state<Provider>(initial.provider);
    let model = $state(initial.model);
    let baseUrl = $state(initial.baseUrl);
    let enabled = $state(initial.enabled);
    let guidance = $state(initial.guidance);
    let apiKey = $state('');
    let removeKey = $state(false);
    let current = $state(initial);

    let testing = $state(false);
    let testResult = $state<{ ok: boolean; text: string } | null>(null);

    const compatible = $derived(provider === 'openai-compatible');
    const defaultModel = $derived(providers.find((p) => p.value === provider)?.defaultModel ?? '');

    function payload() {
        return { provider, model, baseUrl: compatible ? baseUrl : '', apiKey, removeKey, enabled, guidance };
    }

    const unsaved = unsavedChanges(payload);

    const form = actionForm({
        async run() {
            const result = await actions.ai.saveSettings(payload());
            if (!result.error) current = (result.data as { values: AiValues }).values;
            return result;
        },
        onSuccess() {
            apiKey = '';
            removeKey = false;
            testResult = null;
            unsaved.markSaved();
            toast.success(current.configured ? 'AI writing is on.' : 'AI writing settings saved.');
        },
    });

    async function test() {
        testing = true;
        testResult = null;
        const result = await actions.ai.test({});
        testing = false;
        testResult = result.error
            ? { ok: false, text: result.error.message || 'The provider did not answer.' }
            : { ok: true, text: `Connected: ${(result.data as { model: string }).model} answered.` };
    }

    const err = (name: string) => form.errors[name] ?? '';
    const sectionTitle = 'font-sans text-base font-semibold text-foreground';
</script>

<form method="post" onsubmit={form.submit} data-unsaved-own class="space-y-6">
    <section class="{cardClass} space-y-4 p-6" aria-labelledby="ai-status">
        <h2 id="ai-status" class={sectionTitle}>Status</h2>
        <p class="flex items-center gap-2 text-sm" data-ai-status>
            {#if current.configured}
                <CircleCheck class="h-4 w-4 text-status-article-fg" aria-hidden="true" />
                AI writing is on: editors see the AI button in the rich editor.
            {:else}
                <CircleX class="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                AI writing is off: the AI button is hidden in the editors.
            {/if}
        </p>
        <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold text-foreground">
            <input
                type="checkbox"
                bind:checked={enabled}
                class="h-4 w-4 rounded border-border-strong accent-brand-800"
            />
            Turn on AI writing
        </label>
        <p class="rounded-lg bg-surface-alt px-3 py-2 text-xs text-muted-foreground">
            Prompts and the page text you send are processed by the provider you choose. Do not include private
            information about students or staff.
        </p>
    </section>

    <section class="{cardClass} space-y-4 p-6" aria-labelledby="ai-provider">
        <h2 id="ai-provider" class={sectionTitle}>Provider</h2>
        <Field id="provider" label="Provider" error={err('provider')}>
            {#snippet children(props)}
                <select {...props} bind:value={provider} class="{selectClass} w-full">
                    {#each providers as option (option.value)}
                        <option value={option.value}>{PROVIDER_LABELS[option.value]}</option>
                    {/each}
                </select>
            {/snippet}
        </Field>
        {#if compatible}
            <Field
                id="baseUrl"
                label="API address"
                required
                error={err('baseUrl')}
                hint="The base URL of the chat completions API, e.g. https://openrouter.ai/api/v1"
            >
                {#snippet children(props)}
                    <input {...props} type="url" bind:value={baseUrl} class={inputClass} placeholder="https://…" />
                {/snippet}
            </Field>
        {/if}
        <Field
            id="model"
            label="Model"
            required={compatible}
            error={err('model')}
            hint={defaultModel
                ? `Leave empty to use ${defaultModel}.`
                : 'The model name exactly as your provider writes it.'}
        >
            {#snippet children(props)}
                <input {...props} type="text" bind:value={model} class={inputClass} placeholder={defaultModel} />
            {/snippet}
        </Field>
        <Field
            id="apiKey"
            label="API key"
            error={err('apiKey')}
            hint={current.keySet
                ? `A key is saved (${current.keyHint}). Leave empty to keep it.`
                : compatible
                  ? 'Optional for some OpenAI-compatible servers.'
                  : 'Create one in your provider’s dashboard. It is stored encrypted and never shown again.'}
        >
            {#snippet children(props)}
                <input
                    {...props}
                    type="password"
                    autocomplete="off"
                    bind:value={apiKey}
                    disabled={removeKey}
                    class={inputClass}
                    placeholder={current.keySet ? current.keyHint : ''}
                />
            {/snippet}
        </Field>
        {#if current.keySet}
            <label class="flex cursor-pointer items-center gap-2 text-sm text-foreground">
                <input
                    type="checkbox"
                    bind:checked={removeKey}
                    class="h-4 w-4 rounded border-border-strong accent-brand-800"
                />
                <Trash2 class="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                Remove the saved key
            </label>
        {/if}
        <div class="flex flex-wrap items-center gap-3">
            <button
                type="button"
                class={secondaryButtonClass}
                disabled={testing || unsaved.dirty}
                title={unsaved.dirty ? 'Save first: the test uses the saved settings.' : undefined}
                onclick={test}
            >
                {#if testing}<Loader2 class="h-4 w-4 animate-spin" aria-hidden="true" />{:else}<PlugZap
                        class="h-4 w-4"
                        aria-hidden="true"
                    />{/if}
                Test connection
            </button>
            {#if unsaved.dirty}
                <span class="text-xs text-muted-foreground">Save first: the test uses the saved settings.</span>
            {/if}
            <p class="text-sm" role="status" aria-live="polite" data-ai-test>
                {#if testResult}
                    <span class={testResult.ok ? 'text-status-article-fg' : 'text-destructive'}>{testResult.text}</span>
                {/if}
            </p>
        </div>
    </section>

    <section class="{cardClass} space-y-4 p-6" aria-labelledby="ai-style">
        <h2 id="ai-style" class={sectionTitle}>House style</h2>
        <Field
            id="guidance"
            label="Guidance for the AI (optional)"
            error={err('guidance')}
            hint="Tone, words to use or avoid, how to address readers. Sent with every request."
        >
            {#snippet children(props)}
                <textarea {...props} rows="5" maxlength="2000" bind:value={guidance} class={inputClass}></textarea>
            {/snippet}
        </Field>
    </section>

    {#if form.message}
        <p
            class="rounded-lg border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive"
            role="alert"
        >
            {form.message}
        </p>
    {/if}
    <div class="flex justify-end">
        <button type="submit" class={primaryButtonClass} disabled={form.processing}>
            {#if form.processing}<Loader2 class="h-4 w-4 animate-spin" aria-hidden="true" /> Saving…{:else}<Save
                    class="h-4 w-4"
                    aria-hidden="true"
                /> Save{/if}
        </button>
    </div>
</form>

<UnsavedChangesGuard dirty={unsaved.dirty} />
