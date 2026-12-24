import React, { useState, useEffect, Fragment, useMemo } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useForm, Controller } from 'react-hook-form';
import * as yup from 'yup';
import { yupResolver } from '@hookform/resolvers/yup';

import Layout from '../../components/Layout/Layout';
import useTitle from '../../hooks/useTitle';
import Alert from '../../components/UI/Alert';
import Button from '../../components/UI/Button';
import Radios from '../../components/UI/Radios';
import Checkbox from '../../components/UI/Checkbox';
import Select from '../../components/UI/Select';
import LoadingButton from '../../components/UI/LoadingButton';
import Input from '../../components/UI/Input';
import UploadImage from '../../components/Upload/UploadImage';
import UploadFiles from '../../components/Upload/UploadFiles';
import {
  useLazyGetCategoriesQuery,
  useLazyGetProductQuery,
  useAddProductMutation,
  useEditProductMutation
} from '../../service/API';

import styles from './Form.module.less';

const Form = () => {
  const navigate = useNavigate();
  const { id } = useParams();
  useTitle(id ? 'Редагування товару' : 'Додавання товару');

  const schema = yup.object().shape(
    {
      version: yup.mixed(),
      name: yup.string().required('Вкажіть назву товару').min(3, 'Щонайменше 3 символи'),
      description: yup.string().nullable(),
      category: yup
        .number()
        .typeError('Виберіть категорію')
        .required('Виберіть категорію')
        .notOneOf([0], 'Виберіть категорію'),
      price: yup
        .number()
        .typeError('Введіть ціну цілим числом')
        .integer('Ціна має бути цілим числом')
        .min(1, 'Мінімальна ціна — 1 ⭐')
        .required('Вкажіть ціну'),
      image: yup
        .object()
        .shape({
          id: yup.number(),
          name: yup.string(),
          path: yup.string()
        })
        .transform((v, o) => (o === '' ? null : v))
        .nullable(),
      discount: yup
        .number()
        .typeError('Введіть ціле число')
        .transform((v, o) => (o === '' ? null : v))
        .nullable()
        .when('dis_percent', {
          is: (val) => val != null,
          then: (schema) => schema.required('Вкажіть мінімальну кількість для знижки')
        }),
      dis_percent: yup
        .number()
        .typeError('Введіть ціле число')
        .transform((v, o) => (o === '' ? null : v))
        .nullable()
        .when('discount', {
          is: (val) => val != null,
          then: (schema) => schema.required('Вкажіть відсоток знижки')
        }),
      hide: yup.boolean(),
      quantity: yup
        .number()
        .typeError('Введіть число')
        .transform((v, o) => (o === '' ? null : v))
        .nullable(),
      content_type: yup.string().nullable(),
      divider: yup
        .string()
        .nullable()
        .when('content_type', {
          is: 'TEXT_SEPARATED',
          then: (schema) => schema.required('Вкажіть роздільник')
        }),
      content: yup.lazy((val) =>
        Array.isArray(val) ? yup.array().nullable() : yup.string().nullable()
      )
    },
    ['discount', 'dis_percent']
  );

  const {
    control,
    setValue,
    handleSubmit,
    formState: { errors },
    watch,
    reset
  } = useForm({
    defaultValues: {
      name: '',
      description: null,
      category: 0,
      price: '',
      image: null,
      discount: null,
      dis_percent: null,
      hide: false,
      quantity: null,
      content_type: 'TEXT',
      divider: null,
      content: null
    },
    mode: 'onChange',
    resolver: yupResolver(schema)
  });

  const watchedFields = watch(['content_type', 'content', 'divider', 'quantity']);

  const [categories, setCategories] = useState([]);
  const [contentFind, setContentFind] = useState(null);
  const [successSave, setSuccessSave] = useState(false);

  const [getProduct, { isLoading: isProdLoading, isError: isProdError, error: prodError }] =
    useLazyGetProductQuery();
  const [getCategories, { isLoading: isCtgsLoading, isError: isCtgsError, error: ctgsError }] =
    useLazyGetCategoriesQuery();
  const [add, { isLoading: isAddLoading, isSuccess: isAdded, error: addError }] =
    useAddProductMutation();
  const [edit, { isLoading: isEditLoading, isSuccess: isEdited, error: editError }] =
    useEditProductMutation();

  const contentTypeRadios = useMemo(
    () => [
      { label: 'Однаковий текст для всіх', value: 'TEXT' },
      { label: 'Текст із роздільником', value: 'TEXT_SEPARATED' },
      { label: 'Текст за рядками', value: 'TEXT_LINES' },
      { label: 'Файл', value: 'FILE' }
    ],
    []
  );

  useEffect(() => {
    getCategories().then(({ data }) => {
      if (!data) return;
      const ctgs = categoriesExtract(data);
      ctgs.unshift({
        value: 0,
        label: 'Виберіть категорію',
        disabled: true
      });
      setCategories(ctgs);
    });
    if (id) {
      getProduct(id).then(({ data }) => {
        if (data) reset({ ...data, content_type: data.content_type ?? 'TEXT' });
      });
    }
  }, [id, getCategories, getProduct, reset]);

  useEffect(() => {
    if (isAdded || isEdited) {
      setSuccessSave(true);
      const rTimer = setTimeout(() => {
        setSuccessSave(false);
        navigate('/goods', { replace: true });
      }, 1000);
      return () => clearTimeout(rTimer);
    }
  }, [isAdded, isEdited, navigate]);

  useEffect(() => {
    if (watchedFields[0] === 'TEXT_SEPARATED') {
      let lines = (watchedFields[1] ?? '').split(watchedFields[2]);
      if (!watchedFields[2] || !watchedFields[1] || lines.length < 2) {
        setContentFind(null);
      } else {
        setContentFind(lines.length);
      }
    }
    if (watchedFields[0] === 'TEXT_LINES') {
      let lines = (watchedFields[1] ?? '').split(/\r?\n/);
      if (!watchedFields[1] || lines.length < 1) {
        setContentFind(null);
      } else {
        setContentFind(lines.length);
      }
    }
  }, [watchedFields]);

  useEffect(() => {
    contentFind ? setValue('quantity', contentFind) : setValue('quantity', '');
  }, [contentFind]);

  const onSubmitHandler = ({ version, ...data }) => {
    if (id) {
      edit({ ...data, version });
    } else {
      add(data);
    }
  };

  const categoriesExtract = (original, tranformed = Array(), depth = 1) => {
    original.forEach((item) => {
      tranformed.push({ value: item.id, label: '\u00A0\u00A0\u00A0'.repeat(depth) + item.name });
      if (item.children) {
        categoriesExtract(item.children, tranformed, depth + 1);
      }
    });
    return tranformed;
  };

  return (
    <Layout>
      {addError && (
        <Alert type="danger" icon={true}>
          {addError.data?.message || 'Не вдалося додати товар.'}
        </Alert>
      )}
      {editError && (
        <Alert type="danger" icon={true}>
          {editError.data?.message ||
            (editError.status === 409
              ? 'Товар уже змінено. Оновіть сторінку та повторіть зміни.'
              : 'Не вдалося зберегти товар.')}
        </Alert>
      )}
      {isCtgsError && (
        <Alert type="danger" icon={true}>
          {ctgsError.data?.message || 'Не вдалося завантажити категорії.'}
        </Alert>
      )}
      {isProdError && (
        <Alert type="danger" icon={true}>
          {prodError.data?.message || 'Не вдалося завантажити товар.'}
        </Alert>
      )}
      {isCtgsLoading || isProdLoading ? (
        <span className="spinner spinner-demo" id="load-main">
          <span></span>
        </span>
      ) : !isCtgsError && !isProdError && (
        <section>
          <Button
            text="Назад"
            color="blue"
            hollow={true}
            icon="arrow-back"
            onClick={() => navigate('/goods', { replace: true })}></Button>
          <form noValidate className={styles.form} onSubmit={handleSubmit(onSubmitHandler)}>
            <Controller
              name="name"
              control={control}
              render={({ field, fieldState: { error } }) => (
                <Input id="name" label="Назва товару" error={error?.message} {...field} />
              )}
            />
            <div className={`from-group mb-20${errors.category ? ' validation error' : ''}`}>
              <label className="form-label" htmlFor="category">
                Категорія
              </label>
              <Controller
                name="category"
                control={control}
                render={({ field: { onChange, onBlur, value } }) => (
                  <Select
                    id="category"
                    options={categories}
                    selected={value}
                    callback={(e) => {
                      onChange(Number(e));
                      onBlur();
                    }}
                  />
                )}
              />
              {errors.category && (
                <p className="form-caption" style={{ color: '#f05a67' }}>
                  {errors?.category?.message}
                </p>
              )}
            </div>
            <div className="form-group">
              <label className="form-label" htmlFor="description">
                Опис
              </label>
              <Controller
                name="description"
                control={control}
                render={({ field: { value, ...rest }, fieldState: { error } }) => (
                  <textarea
                    id="description"
                    className="input"
                    rows={8}
                    value={value ?? ''}
                    {...rest}></textarea>
                )}
              />
            </div>
            <div className="row mb-20">
              <div className="col-2">
                <Controller
                  name="price"
                  control={control}
                  render={({ field: { value, ...rest }, fieldState: { error } }) => (
                    <Input
                      id="price"
                      label="Ціна"
                      type="number"
                      min={1}
                      step={1}
                      caption="Вкажіть цілу кількість зірок Telegram ⭐"
                      error={error?.message}
                      value={value ?? ''}
                      {...rest}
                    />
                  )}
                />
                <div className="row">
                  <div className="col-2">
                    <Controller
                      name="dis_percent"
                      control={control}
                      render={({ field: { value, ...rest }, fieldState: { error } }) => (
                        <Input
                          id="dis_percent"
                          label="Знижка (%)"
                          error={error?.message}
                          value={value ?? ''}
                          {...rest}
                        />
                      )}
                    />
                  </div>
                  <div className="col-2">
                    <Controller
                      name="discount"
                      control={control}
                      render={({ field: { value, ...rest }, fieldState: { error } }) => (
                        <Input
                          id="discount"
                          label="Знижка від (шт.)"
                          caption="Вкажіть 0, щоб знижка діяла для будь-якої кількості."
                          error={error?.message}
                          value={value ?? ''}
                          {...rest}
                        />
                      )}
                    />
                  </div>
                </div>
              </div>
              <div className="col-2">
                <Controller
                  name="image"
                  control={control}
                  render={({ field: { onChange, onBlur, value } }) => (
                    <UploadImage
                      image={value}
                      setImage={(e) => {
                        onChange(e);
                        onBlur();
                      }}
                    />
                  )}
                />
              </div>
            </div>
            <div className="mb-20">
              <Controller
                name="quantity"
                control={control}
                render={({ field: { value, ...rest }, fieldState: { error } }) => (
                  <Input
                    id="quantity"
                    label="Кількість товару"
                    caption="Залиште поле порожнім, якщо кількість необмежена. Коли товар закінчиться, бот приховає його."
                    disabled={contentFind ? true : false}
                    error={error?.message}
                    value={value ?? ''}
                    {...rest}
                  />
                )}
              />
            </div>
            <div className="row">
              <div className={`col-1 ${styles.content}`}>
                <div className="form-label">Вміст товару</div>
                <Controller
                  name="content_type"
                  control={control}
                  render={({ field: { onChange, value } }) => (
                    <Radios
                      options={contentTypeRadios}
                      selected={value}
                      onChange={(e) => {
                        onChange(e);
                        setValue('content', e.target.value === 'FILE' ? [] : '');
                        setContentFind(null);
                      }}
                    />
                  )}
                />
                {watchedFields[0] === 'TEXT' && (
                  <div className="form-group">
                    <label className="form-label" htmlFor="content_text">
                      Текст
                    </label>
                    <Controller
                      name="content"
                      control={control}
                      render={({ field: { value, ...rest }, fieldState: { error } }) => (
                        <textarea
                          id="content_text"
                          className="input"
                          cols={30}
                          rows={10}
                          value={value ?? ''}
                          {...rest}></textarea>
                      )}
                    />
                  </div>
                )}
                {watchedFields[0] == 'TEXT_SEPARATED' && (
                  <Fragment>
                    <Controller
                      name="divider"
                      control={control}
                      render={({ field: { value, ...rest }, fieldState: { error } }) => (
                        <Input
                          id="divider"
                          label="Роздільник"
                          error={error?.message}
                          value={value ?? ''}
                          {...rest}
                        />
                      )}
                    />
                    <div className="form-group">
                      <label className="form-label" htmlFor="content_text_separated">
                        Текст
                      </label>
                      <Controller
                        name="content"
                        control={control}
                        render={({ field: { value, ...rest }, fieldState: { error } }) => (
                          <textarea
                            id="content_text_separated"
                            className="input"
                            cols={30}
                            rows={10}
                            value={value ?? ''}
                            {...rest}></textarea>
                        )}
                      />
                      {contentFind && (
                        <p className="form-caption">Кількість фрагментів: {contentFind}</p>
                      )}
                    </div>
                  </Fragment>
                )}
                {watchedFields[0] == 'TEXT_LINES' && (
                  <Fragment>
                    <div className="form-group">
                      <label className="form-label" htmlFor="content_text_lines">
                        Текст
                      </label>
                      <Controller
                        name="content"
                        control={control}
                        render={({ field: { value, ...rest }, fieldState: { error } }) => (
                          <textarea
                            id="content_text_lines"
                            className="input"
                            cols={30}
                            rows={10}
                            value={value ?? ''}
                            {...rest}></textarea>
                        )}
                      />
                      {contentFind && <p className="form-caption">Кількість рядків: {contentFind}</p>}
                    </div>
                  </Fragment>
                )}
                {watchedFields[0] === 'FILE' && (
                  <Controller
                    name="content"
                    control={control}
                    render={({ field: { onChange, onBlur, value } }) => (
                      <UploadFiles
                        files={value}
                        setFiles={(e) => {
                          onChange(e);
                          onBlur();
                        }}
                      />
                    )}
                  />
                )}
              </div>
            </div>
            <div className="form-group">
              <Controller
                name="hide"
                control={control}
                render={({ field: { value, onChange } }) => (
                  <Checkbox
                    id="hide"
                    label="Приховати товар"
                    checked={value}
                    onChange={(e) => onChange(e.target.checked)}
                  />
                )}
              />
            </div>
            <LoadingButton
              text="Зберегти"
              color="green"
              icon="save"
              className="align-right"
              type="submit"
              disabled={isAddLoading || isEditLoading || successSave}
              loading={isAddLoading || isEditLoading}
              success={successSave}
            />
          </form>
        </section>
      )}
    </Layout>
  );
};

export default Form;
