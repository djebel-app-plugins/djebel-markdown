# Djebel Markdown Plugin

Provides filters for markdown syntax conversion using Parsedown library.

## Features

- Converts markdown to HTML
- Parses frontmatter metadata from markdown files
- Safe mode enabled (prevents raw HTML injection)
- Automatic line break conversion
- HTML markup escaping for security

## Filters

### app.plugins.markdown.convert_markdown
Converts markdown text to HTML.

### app.plugins.markdown.parse_front_matter
Parses frontmatter from markdown files with `---` delimiters.

### app.plugins.markdown.pre_parse.content
Fires before markdown processing. Use for content preprocessing.

### app.plugins.markdown.pre_process_content
Fires before Parsedown conversion.

### app.plugins.markdown.post_process_content
Fires after Parsedown conversion, receives HTML output.

## Requirements

- PHP 7.4+
- Djebel App 1.0.0+
- Parsedown library (bundled in shared/ directory)

## Version

1.0.0
