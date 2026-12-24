import React, { useEffect, useState } from 'react';
import { useForm, Controller } from 'react-hook-form';
import * as yup from 'yup';
import { yupResolver } from '@hookform/resolvers/yup';

import Layout from '../../components/Layout/Layout';
import useTitle from '../../hooks/useTitle';
import Alert from '../../components/UI/Alert';
import Input from '../../components/UI/Input';
import LoadingButton from '../../components/UI/LoadingButton';
import Switch from '../../components/UI/Switch';
import Tab from '../../components/UI/Tab';
import TabsWrapper from '../../components/UI/TabsWrapper';
import { useGetSettingsQuery, useSetSettingsMutation } from '../../service/API';
import AdminsEdit from './AdminsEdit';

const SettingsPage = () => {
  useTitle('Налаштування');
  const { data, isLoading, isError, error } = useGetSettingsQuery();
  const [save, { isLoading: isSaveLoading, isSuccess, error: saveError }] = useSetSettingsMutation();
  const [successSave, setSuccessSave] = useState(false);

  const schema = yup.object().shape({
    api_key: yup.string().trim(),
    bot_username: yup.string().trim().required('Вкажіть ім’я бота'),
    greetings: yup.string().required('Введіть текст привітання'),
    success_order: yup.string().required('Введіть повідомлення після покупки'),
    terms: yup.string(),
    low_stock_threshold: yup
      .number()
      .typeError('Введіть ціле число від 0')
      .integer('Введіть ціле число')
      .min(0, 'Поріг не може бути від’ємним')
      .required('Вкажіть поріг малого залишку'),
    service: yup.bool().required('Вкажіть режим роботи бота')
  });

  const {
    control,
    handleSubmit,
    reset,
    setValue,
    formState: { errors }
  } = useForm({
    mode: 'onChange',
    resolver: yupResolver(schema)
  });

  const onSubmitHandler = ({ api_key, ...settings }) => {
    if (api_key) settings.api_key = api_key;
    save(settings);
  };

  useEffect(() => {
    if (isSuccess) {
      setValue('api_key', '');
      setSuccessSave(true);
      const timer = setTimeout(() => setSuccessSave(false), 1000);
      return () => clearTimeout(timer);
    }
    setSuccessSave(false);
  }, [isSuccess, setValue]);

  useEffect(() => {
    if (data) {
      reset({
        api_key: '',
        bot_username: data.bot_username ?? '',
        greetings: data.greetings ?? '',
        success_order: data.success_order ?? '',
        terms: data.terms ?? '',
        low_stock_threshold: data.low_stock_threshold ?? 3,
        service: Boolean(Number(data.service))
      });
    }
  }, [data, reset]);

  return (
    <Layout>
      {isError && (
        <Alert type="danger" icon={true}>
          {error.data?.message || 'Не вдалося завантажити налаштування.'}
        </Alert>
      )}
      {saveError && (
        <Alert type="danger" icon={true}>
          {saveError.data?.message || 'Не вдалося зберегти налаштування.'}
        </Alert>
      )}
      {isLoading ? (
        <span className="spinner spinning">
          <span></span>
        </span>
      ) : !isError && (
        <section>
          <form noValidate onSubmit={handleSubmit(onSubmitHandler)}>
            {(errors.greetings || errors.success_order) && (
              <Alert type="danger" icon={true}>
                {errors.greetings?.message || errors.success_order?.message}
              </Alert>
            )}
            <TabsWrapper style="tab-style-02">
              <Tab label="Основні" icon="cog">
                <Controller
                  name="api_key"
                  control={control}
                  render={({ field, fieldState: { error } }) => (
                    <Input
                      id="api_key"
                      label="Токен Telegram-бота"
                      caption={
                        data.api_key_set ? (
                          'Токен уже задано. Щоб залишити його без змін, не заповнюйте це поле.'
                        ) : (
                          <a
                            href="https://core.telegram.org/bots/features#creating-a-new-bot"
                            target="_blank"
                            rel="noreferrer">
                            Як отримати токен
                          </a>
                        )
                      }
                      type="password"
                      autoComplete="new-password"
                      error={error?.message}
                      {...field}
                    />
                  )}
                />
                <Controller
                  name="bot_username"
                  control={control}
                  render={({ field, fieldState: { error } }) => (
                    <Input
                      id="bot_username"
                      label="Ім’я Telegram-бота"
                      addon="@"
                      error={error?.message}
                      {...field}
                    />
                  )}
                />
                <Controller
                  name="service"
                  control={control}
                  render={({ field: { value, onChange } }) => (
                    <Switch
                      id="service"
                      labelTop="Режим роботи бота"
                      labelRight="Режим обслуговування"
                      onChange={(e) => onChange(e.target.checked)}
                      checked={value}
                    />
                  )}
                />
                <Controller
                  name="low_stock_threshold"
                  control={control}
                  render={({ field, fieldState: { error } }) => (
                    <Input
                      id="low_stock_threshold"
                      label="Поріг малого залишку"
                      type="number"
                      min={0}
                      step={1}
                      error={error?.message}
                      {...field}
                    />
                  )}
                />
                <AdminsEdit />
              </Tab>
              <Tab label="Повідомлення" icon="credit-tag">
                {[
                  ['greetings', 'Привітання після запуску бота (/start)'],
                  ['success_order', 'Повідомлення після покупки'],
                  ['terms', 'Умови продажу']
                ].map(([name, label]) => (
                  <div className="form-group" key={name}>
                    <label className="form-label" htmlFor={name}>
                      {label}
                    </label>
                    <Controller
                      name={name}
                      control={control}
                      render={({ field }) => (
                        <textarea id={name} className="input" rows={3} {...field}></textarea>
                      )}
                    />
                  </div>
                ))}
              </Tab>
            </TabsWrapper>
            <LoadingButton
              text="Зберегти"
              color="green"
              icon="save"
              className="align-right"
              type="submit"
              disabled={isSaveLoading}
              loading={isSaveLoading}
              success={successSave}
            />
          </form>
        </section>
      )}
    </Layout>
  );
};

export default SettingsPage;
