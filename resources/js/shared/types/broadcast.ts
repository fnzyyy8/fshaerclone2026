// A pending broadcast popup, shared as page.props.broadcasts.

export interface BroadcastItem {
    id: number;
    title: string | null;
    message: string | null;
    image: string | null;
    seenUrl: string;
}
