import { createSlice } from '@reduxjs/toolkit';

const initialState = {
  isAuth: false,
  user: null,
  themeDark: false,
  menuFull: false,
  refreshToken: null,
  uploadProgress: 0
};

const globalSlice = createSlice({
  name: 'global',
  initialState,
  reducers: {
    setUploadProgress: (state, { payload }) => {
      state.uploadProgress = payload;
    },
    auth: (state, { payload }) => {
      state.isAuth = true;
      state.refreshToken = payload.refresh_token;
      state.user = payload.user;
    },
    rotateRefresh: (state, { payload }) => {
      state.refreshToken = payload;
    },
    deauth: (state) => {
      state.isAuth = false;
      state.refreshToken = null;
      state.user = null;
    },
    toggleTheme: (state) => {
      state.themeDark = !state.themeDark;
    },
    toggleMenu: (state) => {
      state.menuFull = !state.menuFull;
    }
  }
});

export const { setUploadProgress, auth, rotateRefresh, deauth, toggleTheme, toggleMenu } =
  globalSlice.actions;
export default globalSlice.reducer;
