from flask import Flask, request, jsonify
import joblib
import pandas as pd
import os

app = Flask(__name__)

# Memuat model dan preprocessing
BASE_DIR = os.path.dirname(os.path.abspath(__file__))
MODEL_PATH = os.path.join(BASE_DIR, 'model', 'random_forest_hotel.pkl')

model_bundle = joblib.load(MODEL_PATH)

model = model_bundle['model']
encoder = model_bundle['encoder']
cat_cols = model_bundle['cat_cols']
num_cols = model_bundle['num_cols']
feature_columns = model_bundle['feature_columns']

@app.route('/features', methods=['GET'])
def get_features():
    categories = {}

    month_order = [
        'January',
        'February',
        'March',
        'April',
        'May',
        'June',
        'July',
        'August',
        'September',
        'October',
        'November',
        'December'
    ]

    for column, values in zip(cat_cols, encoder.categories_):
        values = [str(value) for value in values]

        if column == 'arrival_date_month':
            values = sorted(
                values,
                key=lambda month: month_order.index(month)
            )

        categories[column] = values

    return jsonify({
        'categorical_features': categories,
        'numerical_features': num_cols
    })

@app.route('/', methods=['GET'])
def home():
    return jsonify({
        'message': 'Hotel Booking Prediction API aktif'
    })


@app.route('/predict', methods=['POST'])
def predict():
    try:
        data = request.get_json()

        input_df = pd.DataFrame([data])

        # Preprocessing fitur kategorikal
        categorical_data = encoder.transform(input_df[cat_cols])

        categorical_df = pd.DataFrame(
            categorical_data.toarray()
            if hasattr(categorical_data, 'toarray')
            else categorical_data,
            columns=[str(i) for i in range(categorical_data.shape[1])]
        )

        # Menggabungkan fitur numerik dan kategorikal
        numerical_df = input_df[num_cols].reset_index(drop=True)

        final_df = pd.concat(
            [numerical_df, categorical_df],
            axis=1
        )

        # Menyesuaikan urutan fitur
        final_df = final_df[feature_columns]

        # Prediksi
        prediction = model.predict(final_df)[0]
        probability = model.predict_proba(final_df)[0]

        return jsonify({
            'prediction': int(prediction),
            'status': 'Batal' if prediction == 1 else 'Tidak Batal',
            'probability': float(max(probability))
        })

    except Exception as e:
        return jsonify({
            'error': str(e)
        }), 400


if __name__ == '__main__':
    app.run(debug=True, port=5000)