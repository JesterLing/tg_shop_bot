import { Mutex } from 'async-mutex';

import { deauth, rotateRefresh } from '../store/reducers/globalSlice';
import { storedRefreshToken } from '../store/middlewares';
import { baseQuery } from './API';

const mutex = new Mutex();

export const baseQueryWithReauth = async (args, api, extraOptions) => {
  await mutex.waitForUnlock();
  let { refreshToken } = api.getState().global;
  let result = await baseQuery(args, api, extraOptions);
  // The second attempt covers a session renewed by another tab that has expired again.
  for (let i = 0; i < 2 && result.error?.status === 401 && api.getState().global.isAuth; i++) {
    const refreshResult = await reAuthQuery(api, extraOptions, refreshToken);
    if (refreshResult.data?.type !== 'success') {
      api.dispatch(deauth());
      window.location.href = '/';
      return refreshResult;
    }
    refreshToken = api.getState().global.refreshToken;
    result = await baseQuery(args, api, extraOptions);
  }
  return result;
};

// The server accepts each refresh token once, so every caller has to share the rotated one.
export const reAuthQuery = (api, extraOptions, usedToken) =>
  mutex.runExclusive(async () => {
    const renewed = { data: { type: 'success' } };
    if (api.getState().global.refreshToken !== usedToken) return renewed;
    // Another tab may have renewed the shared cookie already.
    const stored = storedRefreshToken();
    if (stored && stored !== usedToken) {
      api.dispatch(rotateRefresh(stored));
      return renewed;
    }
    const result = await baseQuery(
      { url: '/refresh', method: 'POST', body: { refresh: usedToken } },
      api,
      extraOptions
    );
    if (result.data?.type === 'success') api.dispatch(rotateRefresh(result.data.refresh_token));
    return result;
  });
