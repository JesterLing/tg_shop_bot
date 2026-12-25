import React from 'react';

import Button from '../../components/UI/Button';
import { formatBytes } from '../../components/Utils';
import { useGetPurchQuery, useGetPaymentQuery } from '../../service/API';

import styles from './DetailsSubRow.module.less';

const DetailsSubRow = ({ row, visibleColumns, setContentModal, onRefund, refreshing }) => {
  const { payment, status } = row.original;
  const {
    data: purch,
    isLoading: isPurchLoading,
    isError: isPurchError,
    error: purchError
  } = useGetPurchQuery(row.original.id);
  const { data: paymentDetails, isLoading: isPayLoading, error: payError } = useGetPaymentQuery(
    payment?.id,
    { skip: !payment?.id || (payment.amount != null && !!payment.telegram_payment_charge_id) }
  );
  const pay = paymentDetails ?? payment;

  if (isPurchLoading || isPayLoading) {
    return (
      <tr>
        <td />
        <td colSpan={visibleColumns.length - 1}>Завантаження…</td>
      </tr>
    );
  }
  return (
    <tr>
      <td />
      <td colSpan={visibleColumns.length - 1}>
        {isPurchError ? (
          purchError.data?.message || 'Не вдалося завантажити товари з цієї покупки.'
        ) : purch?.length ? (
          <table className={styles.internal}>
            <thead>
              <tr>
                <th scope="col">Категорія</th>
                <th scope="col">Товар</th>
                <th scope="col">Кількість</th>
                <th scope="col">Знижка</th>
                <th scope="col">Ціна</th>
                <th scope="col">Вміст</th>
              </tr>
            </thead>
            <tbody>
              {purch.map((row, i) => {
                let con = row.content;
                if (row.content_type === 'FILE') {
                  con = (
                    <ul>
                      {row.content?.map((file, ix) => (
                        <li key={ix}>
                          <div>{file.name}</div>
                          <div>{formatBytes(file.size)}</div>
                        </li>
                      ))}
                    </ul>
                  );
                }
                return (
                  <tr key={i}>
                    <td>{row.category}</td>
                    <td>{row.product}</td>
                    <td>{row.quantity}</td>
                    <td>{row.dis_percent ? `${row.dis_percent}%` : '—'}</td>
                    <td>{Math.round(row.price)} ⭐</td>
                    <td>
                      <Button
                        icon="eye"
                        color="blue"
                        hollow={true}
                        compact={true}
                        title="Переглянути вміст"
                        onClick={() => setContentModal({ visible: true, content: con })}
                      />
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        ) : (
          'Виданих товарів немає.'
        )}

        {payError && (
          <p>{payError.data?.message || 'Не вдалося завантажити дані платежу.'}</p>
        )}
        {pay?.amount != null && (
          <div className="row mt-20">
            <div className="col-2">Сума платежу: {Math.round(pay.amount)} ⭐</div>
            <div className="col-2">
              Ідентифікатор платежу: {pay.telegram_payment_charge_id || '—'}
            </div>
          </div>
        )}
        {['paid', 'delivered', 'refund_failed'].includes(status) && (
          <Button
            className="mt-20"
            text="Повернути кошти"
            color="red"
            hollow={true}
            disabled={refreshing}
            onClick={() => onRefund(row.original)}
          />
        )}
      </td>
    </tr>
  );
};

export default DetailsSubRow;
