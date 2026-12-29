import { handleDelegation, handleTracking, UnrecordedDelegation } from './actions'

const cardanoPressISPOMessages = window.cardanoPressISPOMessages || {
    delegating: '',
    tracking: '',
    unrecorded: '',
}

// A rewards date left blank in the pool settings has no data attribute.
const toEpoch = (value?: string): number | null => {
    const epoch = parseInt(value ?? '')

    return Number.isNaN(epoch) ? null : epoch
}

window.addEventListener('alpine:init', () => {
    window.Alpine.data('cardanoPressISPO', () => ({
        isProcessing: false,
        ration: 1,
        minimum: 1,
        maximum: 2,
        commence: 1 as number | null,
        conclude: 2 as number | null,
        control: 1,
        limit: 2,
        delegate: 1,
        poolId: '',
        epochs: 1,
        address: '',
        trackedReward: '',
        transactionHash: '',
        extraRewards: null as any,

        async init() {
            this.ration = parseFloat(this.$root.dataset.ration || '0')
            this.minimum = parseInt(this.$root.dataset.minimum || '0')
            // A maximum below the minimum leaves no range, so the estimate covers the minimum.
            this.maximum = Math.max(this.minimum, parseInt(this.$root.dataset.maximum || '0'))
            this.commence = toEpoch(this.$root.dataset.commence)
            this.conclude = toEpoch(this.$root.dataset.conclude)
            this.delegate = this.minimum
            this.poolId = this.$root.dataset.pool || window.cardanoPressISPOPool?.id || ''
            // Without both dates, or with them in the wrong order, the length of the offering is unknown,
            // so the estimate covers one epoch.
            this.limit =
                null === this.commence || null === this.conclude
                    ? this.control
                    : Math.max(this.control, this.control + this.conclude - this.commence)

            console.log('CardanoPress ISPO ready!')
        },

        getRewards() {
            if (this.delegate < this.minimum) {
                this.delegate = this.minimum
            }

            if (this.delegate > this.maximum) {
                this.delegate = this.maximum
            }

            if (this.epochs < this.control) {
                this.epochs = this.control
            }

            if (this.epochs > this.limit) {
                this.epochs = this.limit
            }

            return ((this.ration / 100) * this.delegate * this.epochs).toFixed(6)
        },

        async handleDelegation() {
            this.transactionHash = ''

            window.cardanoPress.api.addNotice({
                id: 'ispo-delegation',
                type: 'info',
                text: cardanoPressISPOMessages.delegating,
            })

            this.isProcessing = true

            try {
                const response = await handleDelegation(this.poolId)

                window.cardanoPress.api.removeNotice('ispo-delegation')

                if (response.success) {
                    this.transactionHash = response.data.hash

                    window.cardanoPress.api.addNotice({ type: 'info', text: response.data.message })
                } else {
                    window.cardanoPress.api.addNotice({ type: 'warning', text: response.data })
                }
            } catch (error) {
                window.cardanoPress.api.removeNotice('ispo-delegation')

                if (error instanceof UnrecordedDelegation) {
                    this.transactionHash = error.hash

                    window.cardanoPress.api.addNotice({ type: 'warning', text: cardanoPressISPOMessages.unrecorded })
                } else {
                    window.cardanoPress.api.addNotice({
                        type: 'error',
                        text: error instanceof Error ? error.message : 'Request failed',
                    })
                }
            } finally {
                this.isProcessing = false
            }
        },

        async handleTracking() {
            this.trackedReward = ''
            this.extraRewards = null

            window.cardanoPress.api.addNotice({
                id: 'ispo-tracking',
                type: 'info',
                text: cardanoPressISPOMessages.tracking,
            })

            this.isProcessing = true

            try {
                const response = await handleTracking(this.address)

                window.cardanoPress.api.removeNotice('ispo-tracking')

                if (response.success) {
                    this.trackedReward = response.data.amount.toFixed(6)
                    this.extraRewards = response.data.extra

                    window.cardanoPress.api.addNotice({ type: 'info', text: response.data.message })
                } else {
                    window.cardanoPress.api.addNotice({ type: 'warning', text: response.data })
                }
            } catch (error) {
                window.cardanoPress.api.removeNotice('ispo-tracking')
                window.cardanoPress.api.addNotice({
                    type: 'error',
                    text: error instanceof Error ? error.message : 'Request failed',
                })
            } finally {
                this.isProcessing = false
            }
        },
    }))
})
