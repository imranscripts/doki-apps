# Multi-Diagram Example

This file contains multiple Mermaid diagrams so you can validate the file-based diagram switcher.

## Diagram 1: Flowchart

```mermaid
flowchart TD
    Start([Open Mermaid Viewer]) --> PickFile[Select this example file]
    PickFile --> Switcher{Multiple diagrams found?}
    Switcher -->|Yes| ViewOne[Render first diagram]
    Switcher -->|Next| ViewTwo[Switch to second diagram]
    ViewOne --> Done([Validation complete])
    ViewTwo --> Done
```

## Diagram 2: Sequence Diagram

```mermaid
sequenceDiagram
    participant U as User
    participant A as Mermaid App
    U->>A: Open multi-diagram-example.md
    A-->>U: Show diagram 1 of 3
    U->>A: Click Next
    A-->>U: Render diagram 2
```

## Diagram 3: State Diagram

```mermaid
stateDiagram-v2
    [*] --> Idle
    Idle --> Viewing: file selected
    Viewing --> Switching: next/previous clicked
    Switching --> Viewing: diagram rendered
    Viewing --> [*]: leave app
```
