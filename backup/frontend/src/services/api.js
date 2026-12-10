import axios from 'axios'

const BASE_URL = import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000/api/topics'

export const getGraph    = ()         => axios.get(BASE_URL)
export const addTopic    = (data)     => axios.post(BASE_URL, data)
export const connectTopics = (id1, id2) => axios.post(`${BASE_URL}/relate?id1=${encodeURIComponent(id1)}&id2=${encodeURIComponent(id2)}`)
export const getPath     = (name)     => axios.get(`${BASE_URL}/path?start=${encodeURIComponent(name)}`)
export const recommend   = (name, learned) => axios.get(`${BASE_URL}/recommend`, { params: { current: name, learned } })
export const aiRecommend = (topic)    => axios.get(`${BASE_URL}/ai-recommend?topic=${encodeURIComponent(topic)}`)
export const deleteTopic = (id)       => axios.delete(`${BASE_URL}/${encodeURIComponent(id)}`)
export const chatWithGraph = ({ messages, selectedTopic }) =>
  axios.post(`${BASE_URL}/chat`, { messages, ...(selectedTopic ? { selectedTopic } : {}) })
    .then(({ data }) => {
      if (typeof data === 'string') return data
      if (data?.reply != null) return String(data.reply)
      throw new Error('Chat response missing reply')
    })
