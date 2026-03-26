# Mermaid Viewer App

A Doki app for viewing and rendering Mermaid diagrams from uploaded files or direct input.

## Features

- **File Upload**: Upload markdown or raw Mermaid files directly into the viewer
- **Multi-Diagram Navigation**: Switch between multiple Mermaid blocks found in an uploaded file or pasted markdown
- **Direct Input**: Paste a Mermaid diagram or full markdown content directly
- **Live Preview**: Side-by-side view of code and rendered diagram
- **Edit Mode**: Edit diagram code and see updates in real-time
- **Gallery**: View history of previously viewed diagrams
- **Export**: Download diagrams as SVG files

## Usage

### Uploading Files

1. Use the upload form to select a `.md`, `.markdown`, `.mmd`, `.mermaid`, or `.txt` file
2. Upload the file to open it in the viewer
3. If the file contains multiple Mermaid blocks, use the diagram switcher to move between them

### Creating Custom Diagrams

1. Use the "Paste Mermaid Code or Markdown" section
2. Paste a Mermaid diagram, or paste markdown that contains one or more `mermaid` code blocks
3. Click "Render Diagram" to see the result
4. If multiple Mermaid blocks are found, use the diagram switcher in paste mode

### Editing Diagrams

1. View a diagram
2. Click "Edit Mode"
3. Modify the code
4. Click "Update Diagram" to see changes

## Supported Mermaid Diagram Types

- Flowcharts
- Sequence Diagrams
- Gantt Charts
- Class Diagrams
- State Diagrams
- Entity Relationship Diagrams
- User Journey
- Gitgraph
- Pie Charts
- Requirement Diagrams
- And more!

## Example Diagram Code

```mermaid
graph TD
    A[Start] --> B{Decision}
    B -->|Yes| C[Action 1]
    B -->|No| D[Action 2]
    C --> E[End]
    D --> E
```

## Multi-Diagram Input

The app supports markdown sources that contain Mermaid code blocks in the format:

````markdown
```mermaid
graph TD
    A --> B
```
````

Uploaded and pasted markdown sources use the same multi-diagram switcher, so you can move through several Mermaid blocks without splitting the content first.

## Security

- Uploaded file types and sizes are validated before reading
- Sandboxed app with minimal capabilities

## Storage

- Viewing history is stored in `app/data/apps/mermaid-viewer/history.json`
- Maximum 50 diagrams in history
- History can be cleared via the Gallery page
