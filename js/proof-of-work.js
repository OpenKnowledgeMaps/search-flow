/**
 * Checks whether a hash starts with the required
 * number of zero bits.
 */
function hasLeadingZeroBits(hash, difficulty) {
    const bytes = new Uint8Array(hash);
    const fullBytes = Math.floor(difficulty / 8);
    const remainingBits = difficulty % 8;

    for (let i = 0; i < fullBytes; i++) {
        if (bytes[i] !== 0) {
            return false;
        }
    }

    if (remainingBits === 0) {
        return true;
    }

    return (bytes[fullBytes] >> (8 - remainingBits)) === 0;
}


/**
 * Solves a server-issued SHA-256 challenge.
 */
async function solveSearchChallenge(challenge, difficulty) {
    if (!window.crypto?.subtle) {
        throw new Error("Web Crypto API is not available.");
    }

    const encoder = new TextEncoder();
    const startTime = performance.now();
    const timeout = 30000;

    for (let nonce = 0; nonce <= 0xffffffff; nonce++) {
        if (performance.now() - startTime > timeout) {
            throw new Error("Proof-of-work challenge timed out.");
        }

        const data = encoder.encode(`${challenge}:${nonce}`);

        const hash = await crypto.subtle.digest(
            "SHA-256",
            data
        );

        if (hasLeadingZeroBits(hash, difficulty)) {
            console.debug(
                "Proof of work completed in",
                Math.round(performance.now() - startTime),
                "ms after",
                nonce + 1,
                "attempts"
            );

            return String(nonce);
        }
    }

    throw new Error("Could not solve proof-of-work challenge.");
}