import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick, ref } from 'vue';
import RichTextEditor from '@/Components/RichTextEditor.vue';
import EmailPreview from '@/Components/EmailPreview.vue';

describe('RichTextEditor', () => {
    it('loads sanitized content and emits edits', async () => {
        const w = mount(RichTextEditor, { props: { modelValue: '<p>Ciao<script>x</script></p>' } });
        const editor = w.find('[data-test="editor"]');
        expect(editor.element.innerHTML).toBe('<p>Ciao</p>');
        editor.element.innerHTML = '<p>Ciao Mario</p>';
        await editor.trigger('input');
        expect(w.emitted('update:modelValue').at(-1)).toEqual(['<p>Ciao Mario</p>']);
    });
    it('toolbar runs formatting commands, undo and redo', async () => {
        const w = mount(RichTextEditor, { props: { modelValue: '<p>x</p>' } });
        for (const cmd of ['bold', 'italic', 'ul', 'ol', 'undo', 'redo']) await w.find(`[data-cmd="${cmd}"]`).trigger('click');
        const used = document.execCommand.mock.calls.map((c) => c[0]);
        expect(used).toEqual(expect.arrayContaining(['bold', 'italic', 'insertUnorderedList', 'insertOrderedList', 'undo', 'redo']));
    });
    it('replaces content on external updates (AI apply / restore)', async () => {
        const w = mount(RichTextEditor, { props: { modelValue: '<p>old</p>' } });
        await w.setProps({ modelValue: '<p>new <strong>text</strong></p>' });
        expect(w.find('[data-test="editor"]').element.innerHTML).toBe('<p>new <strong>text</strong></p>');
    });
    it('is read-only when disabled', () => {
        const w = mount(RichTextEditor, { props: { modelValue: '<p>x</p>', disabled: true } });
        expect(w.find('[data-test="editor"]').attributes('contenteditable')).toBe('false');
        expect(w.find('[data-cmd="bold"]').attributes('disabled')).toBeDefined();
    });
});

describe('EmailPreview live sync', () => {
    it('updates the preview as the editor content changes', async () => {
        const body = ref('<p>Gentile {{company_name}},</p>');
        const Host = {
            components: { RichTextEditor, EmailPreview },
            setup: () => ({ body, vars: { company_name: 'Trattoria Da Mario' } }),
            template: '<div><RichTextEditor v-model="body" /><EmailPreview subject="Oggetto {{company_name}}" :body="body" :variables="vars" to="info@x.example" /></div>',
        };
        const w = mount(Host);
        expect(w.find('[data-test="preview-body"]').text()).toBe('Gentile Trattoria Da Mario,');
        expect(w.find('[data-test="preview-subject"]').text()).toBe('Oggetto Trattoria Da Mario');

        const editor = w.find('[data-test="editor"]');
        editor.element.innerHTML = '<p>Buongiorno [Nome]</p><ul><li>punto</li></ul>';
        await editor.trigger('input');
        await nextTick();
        const preview = w.find('[data-test="preview-body"]');
        expect(preview.html()).toContain('<mark class="ph"');
        expect(preview.find('li').text()).toBe('punto');
    });
    it('never renders unsafe html in the preview', () => {
        const w = mount(EmailPreview, { props: { body: '<p>x<img src=x onerror=alert(1)></p><a href="javascript:1">y</a>' } });
        expect(w.find('[data-test="preview-body"]').html()).not.toMatch(/onerror|javascript:|<img/);
    });
    it('toggles device', async () => {
        const w = mount(EmailPreview, { props: { body: '<p>x</p>', device: 'desktop' } });
        await w.findAll('.segmented button')[1].trigger('click');
        expect(w.emitted('update:device')[0]).toEqual(['mobile']);
    });
});
