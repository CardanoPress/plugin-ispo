const getDelegation = async () => {
    const response = await fetch(window.cardanoPress.ajaxUrl, {
        method: 'POST',
        body: new URLSearchParams({
            _wpnonce: window.cardanoPress._nonce,
            action: 'cp-ispo_delegation_data',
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

export const handleDelegation = async () => {
    const response = await getDelegation()

    if (!response.success) {
        return response
    }

    const poolId = response.data
    const result = await window.cardanoPress.wallet.delegationTx(poolId)

    if (!result.success) {
        return result
    }

    try {
        return await window.cardanoPress.api.saveWalletTx(result.data.network, 'delegation', result.data.transaction)
    } catch {
        // The wallet has already submitted the transaction, so it must not be offered again.
        throw new UnrecordedDelegation(result.data.transaction)
    }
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
