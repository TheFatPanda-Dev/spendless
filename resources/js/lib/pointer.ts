/** A mouse or trackpad is the main input, so focusing a field opens no on-screen keyboard. */
export function hasFinePointer(): boolean {
    return (
        typeof window !== 'undefined' &&
        window.matchMedia('(pointer: fine)').matches
    );
}
