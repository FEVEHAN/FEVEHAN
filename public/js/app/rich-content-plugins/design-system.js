/*
 * Rich editor extension for the storefront's design system markup.
 *
 * TipTap drops what its schema does not know: classes, anchors, table roles,
 * data-label, wrapper divs and spans. The page texts rely on all of those
 * (table--stack, badge, alert, #m1 anchors), so this extension keeps them.
 * It adds no build step: it reads TipTap from what Filament already loaded.
 */
const { Extension, Node, Mark, mergeAttributes } = window.FilamentRichEditor.tiptap.core

const ATTRIBUTES = [
    'class',
    'id',
    'role',
    'scope',
    'translate',
    'lang',
    'title',
    'data-label',
    'aria-label',
    'aria-describedby',
    'aria-hidden',
]

const TYPES = [
    'paragraph',
    'heading',
    'blockquote',
    'bulletList',
    'orderedList',
    'listItem',
    'table',
    'tableRow',
    'tableCell',
    'tableHeader',
    'horizontalRule',
    'codeBlock',
    'dsBlock',
    'dsSpan',
    'code',
    'bold',
    'italic',
    'underline',
    'strike',
]

const attributes = Object.fromEntries(
    ATTRIBUTES.map((name) => [
        name,
        {
            default: null,
            parseHTML: (element) => element.getAttribute(name),
            renderHTML: (attrs) => (attrs[name] ? { [name]: attrs[name] } : {}),
        },
    ]),
)

const isOtherBlock = (element) =>
    element.classList.contains('lead') ||
    element.hasAttribute('data-type') ||
    element.hasAttribute('data-config') ||
    element.hasAttribute('data-id')

const Block = Node.create({
    name: 'dsBlock',
    group: 'block',
    content: 'block+',
    defining: true,

    parseHTML() {
        return [{ tag: 'div', priority: 40, getAttrs: (element) => !isOtherBlock(element) && null }]
    },

    renderHTML({ HTMLAttributes }) {
        return ['div', mergeAttributes(HTMLAttributes), 0]
    },
})

const Span = Mark.create({
    name: 'dsSpan',

    parseHTML() {
        return [{ tag: 'span', priority: 40, getAttrs: (element) => (element.getAttribute('class') ? null : false) }]
    },

    renderHTML({ HTMLAttributes }) {
        return ['span', mergeAttributes(HTMLAttributes), 0]
    },
})

/* Filament loads one extension per file, so the wrapper block and span ride along. */
export default Extension.create({
    name: 'dsAttributes',

    addExtensions() {
        return [Block, Span]
    },

    addGlobalAttributes() {
        return [{ types: TYPES, attributes }]
    },
})
