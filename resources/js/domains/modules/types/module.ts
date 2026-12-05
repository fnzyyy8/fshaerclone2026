// Input modules a field account may open (ModuleSelectorController).

export interface InputModule {
    key: string;
    title: string;
    action: string;
    description: string;
    url: string;
    index_url: string;
    /** Full Font Awesome classes, e.g. "fas fa-fire". */
    icon: string;
}

export interface JalurExtraLink {
    label: string;
    url: string;
    icon: string;
}
