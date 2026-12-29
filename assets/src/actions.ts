const getDelegation = async (poolId: string) => {
    const response = await fetch(window.cardanoPress.ajaxUrl, {
        method: 'POST',
        body: new URLSearchParams({
            _wpnonce: window.cardanoPress._nonce,
            action: 'cp-ispo_delegation_data',
            poolId,
        }),
    })

    if (!response.ok) {
        throw new Error(response.statusText || 'Request failed')
    }

    return response.json()
}

// Posts what core's saveWalletTx() posts, but keeps the HTTP status that saveWalletTx() drops.
const recordDelegation = async (network: string, transaction: string) => {
    const response = await fetch(window.cardanoPress.ajaxUrl, {
        method: 'POST',
        body: new URLSearchParams({
            _wpnonce: window.cardanoPress._nonce,
            action: 'cardanopress_wallet_transaction',
            query_network: network,
            transaction_action: 'delegation',
            transaction_hash: transaction,
        }),
    })

    if (!response.ok) {
        throw new Error(response.statusText || 'Request failed')
    }

    return response.json()
}

export class UnrecordedDelegation extends Error {
    constructor(readonly hash: string) {
        super('Delegation sent but not recorded')
    }
}

export const handleDelegation = async (shownPool: string) => {
    const response = await getDelegation(shownPool)

    if (!response.success) {
        return response
    }

    const poolId = response.data
    const result = await window.cardanoPress.wallet.delegationTx(poolId)

    if (!result.success) {
        return result
    }

    try {
        const recorded = await recordDelegation(result.data.network, result.data.transaction)

        if (
            true === recorded?.success &&
            'string' === typeof recorded.data?.message &&
            '' !== result.data.transaction &&
            recorded.data.hash === result.data.transaction
        ) {
            return recorded
        }
    } catch {
    }

    // The wallet has already submitted the transaction, so Delegate must not offer a second one.
    throw new UnrecordedDelegation(result.data.transaction)
}

export const handleTracking = async (stakeAddress: string) => {
    const response = await fetch(window.cardanoPress.ajaxUrl, {
        method: 'POST',
        body: new URLSearchParams({
            _wpnonce: window.cardanoPress._nonce,
            action: 'cp-ispo_track_rewards',
            stakeAddress,
        }),
    })

    if (!response.ok) {
        throw new Error(response.statusText || 'Request failed')
    }

    return response.json()
}
