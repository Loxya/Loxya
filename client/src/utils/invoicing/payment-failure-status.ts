/** Nature de l'échec de la déclaration d'un paiement. */
enum PaymentFailureStatus {
    /** L'administration a refusé le fond de la déclaration. */
    REJECTED = 'REJECTED',

    /** La déclaration n'a pas pu être remise à l'administration. */
    NOT_DELIVERED = 'NOT_DELIVERED',
}

export default PaymentFailureStatus;
