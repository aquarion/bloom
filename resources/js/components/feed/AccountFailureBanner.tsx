export function AccountFailureBanner({
    failedAccounts,
}: {
    failedAccounts: number;
}) {
    if (failedAccounts === 0) {
        return null;
    }

    return (
        <div className="absolute top-4 left-1/2 z-30 -translate-x-1/2 rounded-full bg-black/70 px-3 py-1 text-xs whitespace-nowrap text-white/70">
            Couldn&apos;t load {failedAccounts} account
            {failedAccounts > 1 ? 's' : ''} — retrying…
        </div>
    );
}
