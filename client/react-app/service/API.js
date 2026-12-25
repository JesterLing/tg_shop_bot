import { createApi, fetchBaseQuery } from '@reduxjs/toolkit/query/react';

import { setUploadProgress } from '../store/reducers/globalSlice';
import { reAuthQuery, baseQueryWithReauth } from './customFetch';

export const baseQuery = fetchBaseQuery({
  baseUrl: process.env.PUBLIC_URL,
  prepareHeaders: (headers) => {
    headers.set('X-Requested-With', 'Backend ' + process.env.VERSION);
    return headers;
  }
});

const refreshMailings = (_, { dispatch, queryFulfilled }) => {
  const refresh = async () => {
    // RTK Query deduplicates a refresh against an in-flight poll with an older snapshot.
    await dispatch(serviceAPI.util.getRunningQueryThunk('getMailings', undefined));
    dispatch(serviceAPI.util.invalidateTags(['Mailings']));
  };
  return queryFulfilled.then(refresh, refresh);
};

export const serviceAPI = createApi({
  reducerPath: 'serviceAPI',
  tagTypes: ['Categories', 'Goods', 'Settings', 'Admins', 'Purchases', 'Stats', 'Mailings'],
  baseQuery: baseQueryWithReauth,
  endpoints: (build) => ({
    dashboardInfo: build.query({
      query: () => `/dashboard`
    }),
    getStats: build.query({
      query: ({ from, to }) => ({ url: '/stats', params: { from, to } }),
      providesTags: ['Stats']
    }),
    loginBySecret: build.mutation({
      query: (secret) => ({
        url: '/auth',
        method: 'POST',
        body: { secret: secret }
      })
    }),
    firstStart: build.query({
      query: ({ step, setup_code }) => ({
        url: `/firststart/${step}`,
        headers: { 'X-Setup-Code': setup_code }
      }),
      keepUnusedDataFor: 0
    }),
    setFirstStart: build.mutation({
      query: ({ setup_code, ...data }) => ({
        url: '/firststart',
        method: 'POST',
        headers: { 'X-Setup-Code': setup_code },
        body: data
      })
    }),
    upload: build.mutation({
      queryFn: async (data, api) => {
        return new Promise(function (resolve) {
          var xhr = new XMLHttpRequest();
          const { refreshToken } = api.getState().global;
          let retried = false;
          xhr.open('POST', '/files/upload', true);
          xhr.responseType = 'json';
          xhr.upload.onprogress = (event) => {
            const progress = Math.round((100 * event.loaded) / event.total);
            api.dispatch(setUploadProgress(progress));
          };
          xhr.onload = async () => {
            if (xhr.status >= 200 && xhr.status < 300 && xhr.response?.type === 'success') {
              resolve({ data: xhr.response });
              return;
            }
            if (xhr.status === 401 && !retried && api.getState().global.isAuth) {
              retried = true;
              const refreshResult = await reAuthQuery(api, undefined, refreshToken);
              if (refreshResult.data?.type === 'success') {
                xhr.open('POST', '/files/upload', true);
                xhr.send(data);
                return;
              }
            }
            resolve({ error: { status: xhr.status, data: xhr.response } });
          };
          xhr.onerror = () => {
            resolve({
              error: { status: xhr.status, statusText: xhr.statusText, data: xhr.response }
            });
          };
          xhr.send(data);
        });
      }
    }),
    getCategories: build.query({
      query: () => `/categories`,
      providesTags: (result, error, arg) =>
        result
          ? [...result.map(({ id }) => ({ type: 'Categories', id })), 'Categories']
          : ['Categories']
    }),
    addCategory: build.mutation({
      query: (data) => ({
        url: '/categories',
        method: 'POST',
        body: data
      }),
      invalidatesTags: ['Categories']
    }),
    editCategory: build.mutation({
      query: (data) => ({
        url: '/categories/edit',
        method: 'PUT',
        body: data
      }),
      invalidatesTags: ['Categories']
    }),
    orderCategory: build.mutation({
      query: (data) => ({
        url: '/categories/order',
        method: 'PUT',
        body: data
      }),
      invalidatesTags: ['Categories']
    }),
    deleteCategory: build.mutation({
      query: (data) => ({
        url: '/categories',
        method: 'DELETE',
        body: data
      }),
      invalidatesTags: ['Categories']
    }),
    getGoods: build.query({
      query: () => `/goods`,
      providesTags: (result, error, arg) =>
        result ? [...result.map(({ id }) => ({ type: 'Goods', id })), 'Goods'] : ['Goods']
    }),
    getProduct: build.query({
      query: (id) => `/goods/${id}`
    }),
    addProduct: build.mutation({
      query: (data) => ({
        url: '/goods',
        method: 'POST',
        body: data
      }),
      invalidatesTags: ['Goods']
    }),
    editProduct: build.mutation({
      query: (data) => ({
        url: '/goods',
        method: 'PUT',
        body: data
      }),
      invalidatesTags: ['Goods']
    }),
    delProduct: build.mutation({
      query: (ids) => ({
        url: '/goods',
        method: 'DELETE',
        body: ids
      }),
      invalidatesTags: ['Goods']
    }),
    getUsers: build.query({
      query: (id) => `/users`
    }),
    getMailings: build.query({
      query: () => '/mailings',
      providesTags: ['Mailings']
    }),
    mailing: build.mutation({
      query: (data) => ({
        url: '/mailings',
        method: 'POST',
        body: data
      }),
      onQueryStarted: refreshMailings
    }),
    cancelMailing: build.mutation({
      query: (id) => ({ url: `/mailings/${id}/cancel`, method: 'POST', body: {} }),
      onQueryStarted: refreshMailings
    }),
    getAdmins: build.query({
      query: () => `/settings/admins`,
      providesTags: (result, error, arg) =>
        result ? [...result.map(({ id }) => ({ type: 'Admins', id })), 'Admins'] : ['Admins']
    }),
    setAdmin: build.mutation({
      query: (data) => ({
        url: '/settings/admins',
        method: 'POST',
        body: data
      }),
      invalidatesTags: ['Admins']
    }),
    delAdmin: build.mutation({
      query: (data) => ({
        url: '/settings/admins',
        method: 'DELETE',
        body: data
      }),
      invalidatesTags: ['Admins']
    }),
    getPurchases: build.query({
      query: () => `/purchases`,
      providesTags: ['Purchases']
    }),
    refundPurchase: build.mutation({
      query: (id) => ({ url: `/purchases/${id}/refund`, method: 'POST', body: {} }),
      invalidatesTags: ['Purchases', 'Stats']
    }),
    getPurch: build.query({
      query: (id) => `/purchases/${id}`
    }),
    getPayment: build.query({
      query: (id) => `/purchases/payment/${id}`
    }),
    getSettings: build.query({
      query: () => `/settings`,
      providesTags: () => ['Settings']
    }),
    setSettings: build.mutation({
      query: (data) => ({
        url: '/settings',
        method: 'POST',
        body: data
      }),
      invalidatesTags: ['Settings']
    })
  })
});

export const {
  useDashboardInfoQuery,
  useGetStatsQuery,
  useLoginBySecretMutation,
  useFirstStartQuery,
  useSetFirstStartMutation,
  useGetCategoriesQuery,
  useLazyGetCategoriesQuery,
  useAddCategoryMutation,
  useEditCategoryMutation,
  useOrderCategoryMutation,
  useDeleteCategoryMutation,
  useGetGoodsQuery,
  useLazyGetProductQuery,
  useAddProductMutation,
  useEditProductMutation,
  useDelProductMutation,
  useUploadMutation,
  useGetUsersQuery,
  useGetMailingsQuery,
  useMailingMutation,
  useCancelMailingMutation,
  useGetPurchasesQuery,
  useRefundPurchaseMutation,
  useGetPurchQuery,
  useGetPaymentQuery,
  useGetSettingsQuery,
  useSetSettingsMutation,
  useGetAdminsQuery,
  useSetAdminMutation,
  useDelAdminMutation
} = serviceAPI;

export const emojiMart = createApi({
  reducerPath: 'emojiMart',
  keepUnusedDataFor: 86400,
  baseQuery: fetchBaseQuery({ baseUrl: 'https://cdn.jsdelivr.net/npm/@emoji-mart/' }),
  endpoints: (build) => ({
    emojiSet: build.query({
      query: () => `data`
    }),
    emojiI18n: build.query({
      query: () => `data@latest/i18n/uk.json`
    })
  })
});

export const { useEmojiSetQuery, useEmojiI18nQuery } = emojiMart;
