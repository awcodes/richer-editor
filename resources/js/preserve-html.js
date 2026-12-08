import { commands, Extension, Mark, Node } from '@tiptap/core'
import { Plugin, PluginKey } from '@tiptap/pm/state'

// Mirrors Awcodes\RicherEditor\Extensions\PreserveHtml\HtmlAttributes. The PHP side turns
// stored HTML into the document the editor receives, so these lists only decide what is
// kept when HTML is pasted into the editor; they must still name the same attributes.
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
    'image',
    'horizontalRule',
    'hardBreak',
    'details',
    'detailsSummary',
    'detailsContent',
    'grid',
    'gridColumn',
    'lead',
    'link',
    'bold',
    'italic',
    'underline',
    'strike',
    'subscript',
    'superscript',
    'code',
    'highlight',
    'small',
    'textColor',
    'htmlAnchor',
    'htmlDiv',
    'htmlInlineDiv',
    'htmlSpan',
]

const OWNED = {
    paragraph: { styles: ['text-align'] },
    heading: { styles: ['text-align'] },
    orderedList: { attributes: ['start'] },
    tableCell: { attributes: ['colspan', 'rowspan', 'data-colwidth'] },
    tableHeader: { attributes: ['colspan', 'rowspan', 'data-colwidth'] },
    image: {
        attributes: ['src', 'alt', 'title', 'width', 'height', 'data-id', 'loading'],
        styles: ['width', 'height'],
    },
    link: { attributes: ['href', 'target', 'rel', 'hreflang', 'referrerpolicy'] },
    grid: {
        attributes: ['data-cols', 'data-from-breakpoint'],
        classes: ['grid-layout'],
        styles: ['--cols'],
    },
    gridColumn: { attributes: ['data-col-span'], classes: ['grid-layout-col'], styles: ['--col-span'] },
    lead: { classes: ['lead'] },
    textColor: { attributes: ['data-color'], classes: ['color'], styles: ['--color', '--dark-color'] },
    highlight: { attributes: ['data-color'], styles: ['background-color'] },
}

const INLINE_TAGS = [
    'a', 'abbr', 'b', 'bdi', 'bdo', 'br', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'font', 'i', 'img', 'ins',
    'kbd', 'label', 'mark', 'q', 's', 'samp', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'time', 'u', 'var', 'wbr',
]

const URL_ATTRIBUTES = ['href', 'src', 'srcset', 'action', 'formaction', 'poster', 'background', 'cite', 'xlink:href']

// In the editor the attributes are written with this prefix, so a class such as `sr-only`
// or `hidden` cannot hide content from the person editing it. Pasting reads both forms.
const EDITOR_PREFIX = 'data-html-'

const isAllowed = (name, value) => {
    const lowerName = name.toLowerCase()

    if (!/^[a-zA-Z_][a-zA-Z0-9_.:-]*$/.test(name) || lowerName.startsWith('on')) {
        return false
    }

    if (['srcdoc', 'contenteditable'].includes(lowerName)) {
        return false
    }

    if (URL_ATTRIBUTES.includes(lowerName) && typeof value === 'string') {
        return !/^(javascript|vbscript|data):/i.test(value.replace(/[\x00-\x20]/g, ''))
    }

    return true
}

const withoutClasses = (value, owned) => {
    const classes = value.split(/\s+/).filter((name) => name !== '' && !owned.includes(name))

    return classes.length ? classes.join(' ') : null
}

const withoutStyles = (value, owned) => {
    const declarations = value.split(';')
    const kept = declarations.filter(
        (declaration) => !owned.includes(declaration.split(':')[0].trim().toLowerCase()),
    )

    if (kept.length === declarations.length) {
        return value
    }

    const style = kept.join(';').replace(/^[\s;]+|[\s;]+$/g, '')

    return style === '' ? null : `${style};`
}

const readAttributes = (element, owned = {}) => {
    const attributes = {}

    for (const attribute of Array.from(element.attributes ?? [])) {
        let name = attribute.name

        if (name.startsWith(EDITOR_PREFIX)) {
            name = name.slice(EDITOR_PREFIX.length)
        } else if (element.hasAttribute(`${EDITOR_PREFIX}${name}`)) {
            continue
        }

        if (name.startsWith('data-richer-editor-') || !isAllowed(name, attribute.value)) {
            continue
        }

        let value = attribute.value

        if ((owned.attributes ?? []).includes(name)) {
            value = null
        } else if (name === 'class' && owned.classes) {
            value = withoutClasses(value, owned.classes)
        } else if (name === 'style' && owned.styles) {
            value = withoutStyles(value, owned.styles)
        }

        attributes[name] = value
    }

    return Object.keys(attributes).length ? attributes : null
}

const renderAttributes = (attributes) => {
    if (!attributes || typeof attributes !== 'object') {
        return {}
    }

    const rendered = {}

    for (const [name, value] of Object.entries(attributes)) {
        if (value === null || value === undefined || !isAllowed(name, value)) {
            continue
        }

        rendered[`${EDITOR_PREFIX}${name}`] = String(value)
    }

    return rendered
}

const hasInlineContent = (element) =>
    Array.from(element.childNodes).some((child) => {
        if (child.nodeType === 3) {
            return child.textContent.trim() !== ''
        }

        return child.nodeType === 1 && INLINE_TAGS.includes(child.nodeName.toLowerCase())
    })

const parseSection = (row) => {
    const section = row.parentElement

    if (!section) {
        return null
    }

    const tag = section.nodeName.toLowerCase()

    if (tag === 'table') {
        return { tag: '', index: 0, attributes: null }
    }

    if (!['thead', 'tbody', 'tfoot'].includes(tag)) {
        return null
    }

    return {
        tag,
        index: Array.from(section.parentElement?.children ?? []).indexOf(section),
        attributes: readAttributes(section),
    }
}

const parseCaption = (table) => {
    const caption = Array.from(table.children).find((child) => child.nodeName.toLowerCase() === 'caption')

    return caption ? { text: caption.textContent, attributes: readAttributes(caption) } : null
}

// Text and inline nodes written straight into a node that holds only blocks, such as an
// image or an empty anchor between two paragraphs at the top of the document. The PHP
// side keeps them where they are, but the editor would wrap them in a plain paragraph as
// soon as it sets its content, and that paragraph would be saved. They are wrapped here in
// a paragraph marked `htmlLoose` instead, which the PHP side renders without its `<p>`.
// List items are left to Filament, which already wraps their text in paragraphs.
const wrapLooseInline = (node, schema) => {
    if (!node || typeof node !== 'object' || Array.isArray(node) || !Array.isArray(node.content)) {
        return node
    }

    const type = schema.nodes[node.type]
    const isInline = (child) => child?.type === 'text' || schema.nodes[child?.type]?.isInline === true

    let content = node.content.map((child) => wrapLooseInline(child, schema))

    if (type && !type.inlineContent && type.name !== 'listItem' && content.some(isInline)) {
        const wrapped = []
        let paragraph = null

        for (const child of content) {
            if (!isInline(child)) {
                wrapped.push(child)
                paragraph = null

                continue
            }

            if (!paragraph) {
                paragraph = { type: 'paragraph', attrs: { htmlLoose: true }, content: [] }
                wrapped.push(paragraph)
            }

            paragraph.content.push(child)
        }

        content = wrapped
    }

    return { ...node, content }
}

const isCell = (node) => ['cell', 'header_cell'].includes(node?.type.spec.tableRole)

// The table plugin's own transactions carry its `fix-tables` plugin key as meta.
const isFixTables = (transaction) => Object.keys(transaction.meta ?? {}).some((key) => key.startsWith('fix-tables$'))

// The table plugin makes every table rectangular: it appends empty cells to rows shorter
// than the widest one, and shrinks spans that overlap. A browser renders such a table as
// it was written, so this marks the cells it added (`htmlPadding`) and records the spans
// it changed (`htmlSpans`), and the PHP side renders the table as it was stored.
const rememberTableFixes = (transactions, state) => {
    const padded = []
    const spans = []

    transactions.forEach((transaction, index) => {
        if (!isFixTables(transaction)) {
            return
        }

        const toState = (pos, stepIndex) => {
            let mapped = transaction.mapping.slice(stepIndex + 1).map(pos, 1)

            for (const later of transactions.slice(index + 1)) {
                mapped = later.mapping.map(mapped, 1)
            }

            return mapped
        }

        transaction.steps.forEach((step, stepIndex) => {
            const before = transaction.docs[stepIndex]
            const after = transaction.docs[stepIndex + 1] ?? transaction.doc

            // A cell's attributes changed: a replace around step, from `setNodeMarkup`.
            if ('gapFrom' in step) {
                const oldCell = before.nodeAt(step.from)
                const newCell = after.nodeAt(step.from)

                if (!isCell(oldCell) || !isCell(newCell)) {
                    return
                }

                if (oldCell.attrs.colspan === newCell.attrs.colspan && oldCell.attrs.rowspan === newCell.attrs.rowspan) {
                    return
                }

                spans.push({
                    pos: toState(step.from, stepIndex),
                    from: oldCell.attrs.htmlSpans?.from ?? { colspan: oldCell.attrs.colspan, rowspan: oldCell.attrs.rowspan },
                    to: { colspan: newCell.attrs.colspan, rowspan: newCell.attrs.rowspan },
                })

                return
            }

            // Cells inserted into a row: a replace step that removes nothing.
            if (!('slice' in step) || step.from !== step.to) {
                return
            }

            let pos = step.from

            step.slice.content.forEach((node) => {
                if (isCell(node)) {
                    padded.push(toState(pos, stepIndex))
                }

                pos += node.nodeSize
            })
        })
    })

    if (!padded.length && !spans.length) {
        return null
    }

    const tr = state.tr

    for (const pos of padded) {
        if (isCell(tr.doc.nodeAt(pos))) {
            tr.setNodeAttribute(pos, 'htmlPadding', true)
        }
    }

    for (const { pos, from, to } of spans) {
        if (isCell(tr.doc.nodeAt(pos))) {
            tr.setNodeAttribute(pos, 'htmlSpans', { from, to })
        }
    }

    return tr.docChanged ? tr : null
}

// Below every other rule for the same tag, so Filament's grids, leads, details and custom
// blocks keep their own nodes.
const FALLBACK_PRIORITY = 1

const HtmlDiv = Node.create({
    name: 'htmlDiv',
    group: 'block',
    content: 'block*',
    defining: true,

    parseHTML() {
        return [
            {
                tag: 'div',
                priority: FALLBACK_PRIORITY,
                getAttrs: (element) => (hasInlineContent(element) ? false : null),
            },
        ]
    },

    renderHTML({ HTMLAttributes }) {
        return ['div', HTMLAttributes, 0]
    },
})

const HtmlInlineDiv = Node.create({
    name: 'htmlInlineDiv',
    group: 'block',
    content: 'inline*',
    defining: true,

    parseHTML() {
        return [
            {
                tag: 'div',
                priority: FALLBACK_PRIORITY,
                getAttrs: (element) => (hasInlineContent(element) ? null : false),
            },
        ]
    },

    renderHTML({ HTMLAttributes }) {
        return ['div', HTMLAttributes, 0]
    },
})

const HtmlAnchor = Node.create({
    name: 'htmlAnchor',
    group: 'inline',
    inline: true,
    atom: true,
    selectable: false,

    parseHTML() {
        return [
            {
                tag: 'a',
                getAttrs: (element) =>
                    element.hasAttribute('href') || element.childNodes.length ? false : null,
            },
        ]
    },

    renderHTML({ HTMLAttributes }) {
        return ['a', HTMLAttributes]
    },
})

const HtmlSpan = Mark.create({
    name: 'htmlSpan',
    excludes: '',

    parseHTML() {
        return [
            {
                tag: 'span',
                // Spans that Filament's text color claims are left to it.
                getAttrs: (element) => (element.classList.contains('color') ? false : null),
            },
        ]
    },

    renderHTML({ HTMLAttributes }) {
        return ['span', HTMLAttributes, 0]
    },
})

export default Extension.create({
    name: 'htmlAttributes',

    addExtensions() {
        return [HtmlAnchor, HtmlDiv, HtmlInlineDiv, HtmlSpan]
    },

    onBeforeCreate() {
        this.editor.setOptions({ content: wrapLooseInline(this.editor.options.content, this.editor.schema) })
    },

    // Filament sets the content again whenever its state changes. Replaces the core command.
    addCommands() {
        return {
            setContent:
                (content, options) =>
                (props) =>
                    commands.setContent(wrapLooseInline(content, props.editor.schema), options)(props),
        }
    },

    addProseMirrorPlugins() {
        return [
            new Plugin({
                key: new PluginKey('htmlTableFixes'),
                appendTransaction: (transactions, oldState, state) => rememberTableFixes(transactions, state),
            }),
        ]
    },

    addGlobalAttributes() {
        return [
            ...TYPES.map((type) => ({
                types: [type],
                attributes: {
                    htmlAttributes: {
                        default: null,
                        keepOnSplit: false,
                        parseHTML: (element) => readAttributes(element, OWNED[type]),
                        renderHTML: (attributes) => renderAttributes(attributes.htmlAttributes),
                    },
                },
            })),
            {
                types: ['table'],
                attributes: {
                    htmlCaption: {
                        default: null,
                        parseHTML: parseCaption,
                        renderHTML: () => ({}),
                    },
                },
            },
            {
                types: ['paragraph'],
                attributes: {
                    htmlLoose: {
                        default: null,
                        keepOnSplit: false,
                        parseHTML: () => null,
                        renderHTML: () => ({}),
                    },
                },
            },
            {
                types: ['tableCell', 'tableHeader'],
                attributes: {
                    htmlPadding: {
                        default: null,
                        parseHTML: () => null,
                        renderHTML: () => ({}),
                    },
                    htmlSpans: {
                        default: null,
                        parseHTML: () => null,
                        renderHTML: () => ({}),
                    },
                },
            },
            {
                types: ['tableRow'],
                attributes: {
                    htmlSection: {
                        default: null,
                        keepOnSplit: false,
                        parseHTML: parseSection,
                        renderHTML: () => ({}),
                    },
                    htmlRowless: {
                        default: null,
                        keepOnSplit: false,
                        parseHTML: () => null,
                        renderHTML: () => ({}),
                    },
                },
            },
            {
                types: ['listItem'],
                attributes: {
                    htmlLayout: {
                        default: null,
                        keepOnSplit: false,
                        parseHTML: () => null,
                        renderHTML: () => ({}),
                    },
                },
            },
        ]
    },
})
