export default function PreviewLoading() {
    return (
        <div role="status" className="preview-indicator">
            <span className="sr-only">Pratinjau sedang dimuat.</span>
            <div className="preview-indicator-sheet" aria-hidden="true">
                <span />
                <span />
                <span />
            </div>
        </div>
    );
}
