import React, { useState, useMemo, useCallback } from 'react';

import Layout from '../../components/Layout/Layout';
import useTitle from '../../hooks/useTitle';
import DataTable from '../../components/DataTable/DataTable';
import Alert from '../../components/UI/Alert';
import Modal from '../../components/UI/Modal';
import { useGetPurchasesQuery } from '../../service/API';
import { collectUserName, formatTimesmap } from '../../components/Utils';
import DetailsSubRow from './DetailsSubRow';

import styles from '../../components/DataTable/DataTable.module.less';

const Purchases = () => {
  useTitle('Покупки');

  const { data, isLoading, isError, error } = useGetPurchasesQuery();
  const [contentModal, setContentModal] = useState({ visible: false, content: '' });

  const columns = useMemo(() => {
    return [
      {
        Header: () => null,
        id: 'expander',
        Cell: ({ row }) => (
          <span
            {...row.getToggleRowExpandedProps({
              title: row.isExpanded ? 'Сховати подробиці' : 'Показати подробиці',
              onClick: (e) => {
                e.stopPropagation();
                row.toggleRowExpanded();
              },
              className: row.isExpanded
                ? styles.expand + ' ' + styles.close
                : styles.expand + ' ' + styles.open
            })}></span>
        )
      },
      {
        Header: '#ID',
        accessor: 'id'
      },
      {
        Header: 'Покупець',
        accessor: (row) => row.user.user_id,
        Cell: ({ row, value }) => {
          let name = collectUserName({
            username: row.original.user.username,
            first_name: row.original.user.first_name,
            last_name: row.original.user.last_name
          });
          return (
            <a href={`tg://user?id=${value}`} target="_blank" title={value}>
              {name}
            </a>
          );
        }
      },
      {
        Header: 'Сума',
        accessor: 'sum',
        Cell: ({ value }) => `${Math.round(value)} ⭐`
      },
      {
        Header: 'Статус',
        accessor: 'status',
        Cell: ({ value }) => {
          switch (value) {
            case 'pending':
              return <span className="label accent">Очікує оплати</span>;
            case 'paid':
              return <span className="label okay">Оплачено</span>;
            case 'delivered':
              return <span className="label okay">Видано</span>;
            case 'expired':
              return <span className="label">Прострочено</span>;
            case 'refunded':
              return <span className="label warning">Повернено</span>;
            case 'refund_failed':
              return <span className="label danger">Помилка повернення</span>;
            default:
              return <span className="label">Невідомо</span>;
          }
        }
      },
      {
        Header: 'Дата',
        accessor: 'date',
        Cell: ({ value }) => formatTimesmap(value),
        sortType: 'alphanumeric'
      }
    ];
  }, []);

  const getRowId = (row, relativeIndex, parent) => {
    return parent ? [parent.id, row.id].join('.') : row.id;
  };

  const renderRowSubComponent = useCallback(
    ({ row, rowProps, visibleColumns }) => (
      <DetailsSubRow
        row={row}
        rowProps={rowProps}
        visibleColumns={visibleColumns}
        setContentModal={setContentModal}
      />
    ),
    []
  );

  return (
    <Layout>
      {isError && (
        <Alert type="danger" icon={true}>
          {error.data?.message || 'Не вдалося завантажити покупки.'}
        </Alert>
      )}
      {isLoading ? (
        <span className="spinner spinner-demo" id="load-main">
          <span></span>
        </span>
      ) : !isError && (
        <section>
          <Modal
            visible={{
              get: contentModal.visible,
              set: (val) => setContentModal({ ...contentModal, visible: val })
            }}>
            {contentModal.content}
          </Modal>
          {!data.length ? (
            <p className="mt-20 mh-5">Покупок поки немає.</p>
          ) : (
            <DataTable
              columns={columns}
              data={data}
              getRowId={getRowId}
              group={() => {}}
              renderRowSubComponent={renderRowSubComponent}
            />
          )}
        </section>
      )}
    </Layout>
  );
};

export default Purchases;
